import argparse
import io
import logging
import os
import re
import time
import warnings
from typing import Dict, List, Tuple

import numpy as np
from PIL import Image
from rembg import new_session, remove
from sentence_transformers import SentenceTransformer

import openpyxl
from openpyxl.chart import BarChart, DoughnutChart, Reference
from openpyxl.chart.label import DataLabelList
from openpyxl.drawing.image import Image as XLImage
from openpyxl.formatting.rule import ColorScaleRule
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter

# Chan log rac tu transformers / tensorflow
os.environ["TF_CPP_MIN_LOG_LEVEL"] = "3"
warnings.filterwarnings("ignore")
logging.getLogger("transformers").setLevel(logging.ERROR)
logging.getLogger("sentence_transformers").setLevel(logging.ERROR)

SUPPORTED_EXTENSIONS = {".jpg", ".jpeg", ".png", ".webp"}
MAX_DIM = 1024  # Giong api_vector.py

# Mau sac thong nhat cho bao cao khoa luan
HEADER_FILL = PatternFill("solid", fgColor="1F4E78")
SUBHEADER_FILL = PatternFill("solid", fgColor="D9E1F2")
SECTION_FILL = PatternFill("solid", fgColor="EDF2F8")
CORRECT_FILL = PatternFill("solid", fgColor="C6EFCE")
WRONG_FILL = PatternFill("solid", fgColor="FFC7CE")
SUGGEST_FILL = PatternFill("solid", fgColor="FFEB9C")
UNKNOWN_FILL = PatternFill("solid", fgColor="F2F2F2")
ROW_ALT_FILL = PatternFill("solid", fgColor="F9FAFB")

HEADER_FONT = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
TITLE_FONT = Font(name="Calibri", size=14, bold=True, color="1F4E78")
SUBTITLE_FONT = Font(name="Calibri", size=11, bold=True, color="1F4E78")
REGULAR_FONT = Font(name="Calibri", size=10, color="000000")
BOLD_FONT = Font(name="Calibri", size=10, bold=True, color="000000")
CORRECT_FONT = Font(name="Calibri", size=10, bold=True, color="006100")
WRONG_FONT = Font(name="Calibri", size=10, bold=True, color="9C0006")
SUGGEST_FONT = Font(name="Calibri", size=10, bold=True, color="9C6500")

THIN_BORDER = Border(
    left=Side(style="thin", color="D9D9D9"),
    right=Side(style="thin", color="D9D9D9"),
    top=Side(style="thin", color="D9D9D9"),
    bottom=Side(style="thin", color="D9D9D9"),
)
DIAG_BORDER = Border(
    left=Side(style="medium", color="1F4E78"),
    right=Side(style="medium", color="1F4E78"),
    top=Side(style="medium", color="1F4E78"),
    bottom=Side(style="medium", color="1F4E78"),
)
BEST_WRONG_BORDER = Border(
    left=Side(style="medium", color="C00000"),
    right=Side(style="medium", color="C00000"),
    top=Side(style="medium", color="C00000"),
    bottom=Side(style="medium", color="C00000"),
)


def read_system_thresholds(project_root: str) -> Tuple[float, float]:
    """Doc min_similarity va high_similarity tu config/PercentMatching.php (khong hardcode)."""
    cfg_path = os.path.join(project_root, "config", "PercentMatching.php")
    if not os.path.exists(cfg_path):
        raise FileNotFoundError(f"Khong tim thay file cau hinh: {cfg_path}")

    with open(cfg_path, "r", encoding="utf-8") as f:
        content = f.read()

    m_min = re.search(r"['\"]min_similarity['\"]\s*=>\s*([0-9]*\.?[0-9]+)", content)
    m_high = re.search(r"['\"]high_similarity['\"]\s*=>\s*([0-9]*\.?[0-9]+)", content)
    if not m_min or not m_high:
        raise RuntimeError(f"Khong doc duoc min_similarity hoac high_similarity tu {cfg_path}")

    return float(m_min.group(1)), float(m_high.group(1))


def configure_model_cache(project_root: str) -> None:
    """Tro cache model ve thu muc ai_services/models hien co trong du an."""
    local_models_dir = os.path.join(project_root, "ai_services", "models")
    if os.path.isdir(local_models_dir):
        os.environ["SENTENCE_TRANSFORMERS_HOME"] = local_models_dir
        os.environ["HUGGINGFACE_HUB_CACHE"] = local_models_dir


def scan_image_folder(folder_path: str, label: str) -> Tuple[Dict[str, Tuple[str, str]], List[str], int]:
    """Quet anh truc tiep trong thu muc, kiem tra dinh dang, trung ma va tinh toan ven anh."""
    logs: List[str] = []
    valid_map: Dict[str, Tuple[str, str]] = {}
    seen_codes: Dict[str, List[str]] = {}
    rejected_count = 0

    for entry in sorted(os.listdir(folder_path)):
        full_path = os.path.join(folder_path, entry)
        if not os.path.isfile(full_path):
            continue

        stem, ext = os.path.splitext(entry)
        if ext.lower() not in SUPPORTED_EXTENSIONS:
            logs.append(f"[{label}] Bo qua dinh dang khong ho tro: {entry}")
            rejected_count += 1
            continue

        code_key = stem.strip().lower()
        if not code_key:
            logs.append(f"[{label}] Bo qua file khong co ma san pham: {entry}")
            rejected_count += 1
            continue

        seen_codes.setdefault(code_key, []).append(entry)

    for code_key, files in seen_codes.items():
        if len(files) > 1:
            logs.append(f"[{label}] LOI TRUNG MA '{code_key}': {', '.join(files)} -> Loai tat ca.")
            rejected_count += len(files)
            continue

        filename = files[0]
        full_path = os.path.join(folder_path, filename)
        try:
            with Image.open(full_path) as img:
                img.verify()
            display_code = os.path.splitext(filename)[0].strip()
            valid_map[code_key] = (display_code, full_path)
        except Exception as e:
            logs.append(f"[{label}] LOI DOC ANH '{filename}': {e}")
            rejected_count += 1

    return valid_map, logs, rejected_count


def preprocess_with_rembg(image_path: str, rembg_session) -> Tuple[Image.Image, float]:
    """Tai su dung dung quy trinh clean_and_remove_background() cua api_vector.py (khong ghi de anh goc)."""
    t0 = time.perf_counter()
    try:
        raw_img = Image.open(image_path)
        if raw_img.width > MAX_DIM or raw_img.height > MAX_DIM:
            raw_img.thumbnail((MAX_DIM, MAX_DIM), Image.Resampling.LANCZOS)

        raw_img = raw_img.convert("RGBA")
        nobg = remove(raw_img, session=rembg_session)

        white_bg = Image.new("RGB", nobg.size, (255, 255, 255))
        white_bg.paste(nobg, mask=nobg.split()[3])
        return white_bg, time.perf_counter() - t0
    except Exception as e:
        print(f"  [WARN] RemBG loi voi {os.path.basename(image_path)} ({e}), dung anh goc RGB.")
        fallback = Image.open(image_path).convert("RGB")
        return fallback, time.perf_counter() - t0


def encode_clip(model: SentenceTransformer, img: Image.Image) -> Tuple[np.ndarray, float]:
    """Trich xuat vector 512 chieu bang CLIP ViT-B/16."""
    t0 = time.perf_counter()
    vec = np.asarray(model.encode(img), dtype=np.float32)
    return vec, time.perf_counter() - t0


def cosine_similarity_batch(query_vec: np.ndarray, ref_matrix: np.ndarray) -> Tuple[np.ndarray, float]:
    """Tinh cosine similarity giua 1 anh test va toan bo anh train."""
    t0 = time.perf_counter()
    q_norm = np.linalg.norm(query_vec)
    r_norms = np.linalg.norm(ref_matrix, axis=1)
    denom = np.maximum(q_norm * r_norms, 1e-12)
    sims = np.dot(ref_matrix, query_vec) / denom
    return sims, time.perf_counter() - t0


def classify_similarity_group(sim: float, min_sim: float, high_sim: float) -> str:
    if sim >= high_sim:
        return "Khớp hoàn toàn"
    if sim >= min_sim:
        return "Sản phẩm gợi ý"
    return "Không có kết quả phù hợp"


def make_excel_thumbnail(image_path: str, max_size: int = 80) -> XLImage:
    """Tao thumbnail giu nguyen ty le anh de chen vao Excel."""
    with Image.open(image_path) as img:
        img = img.convert("RGB")
        img.thumbnail((max_size, max_size), Image.Resampling.LANCZOS)
        buf = io.BytesIO()
        img.save(buf, format="PNG")
        buf.seek(0)
        xl_img = XLImage(buf)
        xl_img.width = img.width
        xl_img.height = img.height
        return xl_img


def style_header_row(ws, row_idx: int, col_count: int, start_col: int = 1) -> None:
    ws.row_dimensions[row_idx].height = 28
    for c in range(start_col, start_col + col_count):
        cell = ws.cell(row=row_idx, column=c)
        cell.fill = HEADER_FILL
        cell.font = HEADER_FONT
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
        cell.border = THIN_BORDER


def validate_consistency(n: int, stats: dict, cm_counts: np.ndarray, sim_matrix: np.ndarray) -> None:
    """Kiem tra tinh nhat quan (Muc 11) truoc khi xuat bao cao Excel."""
    assert stats["group_high"] + stats["group_suggest"] + stats["group_none"] == n, \
        "Tong 3 nhom similarity phai bang tong so anh kiem thu hop le!"
    group_pct_sum = stats["group_high_rate"] + stats["group_suggest_rate"] + stats["group_none_rate"]
    assert abs(group_pct_sum - 1.0) < 1e-9, "Tong ty le 3 nhom similarity phai bang 100%!"
    assert stats["correct_count"] + stats["wrong_count"] + stats["unknown_count"] == n, \
        "Tong (Dung + Sai + Khong nhan dien) phai bang tong so anh kiem thu hop le!"
    assert abs((stats["accuracy"] + stats["error_rate"]) - 1.0) < 1e-9, \
        "Tong Accuracy va Error Rate phai bang 100%!"
    assert int(np.sum(cm_counts)) == n, \
        "Tong cac o trong Confusion Matrix phai khop tong so anh kiem thu!"
    assert sim_matrix.shape == (n, n), \
        "Kich thuoc Similarity Matrix phai la N x N!"


def build_excel_report(
    output_path: str,
    min_sim: float,
    high_sim: float,
    product_codes: List[str],
    train_paths: Dict[str, str],
    details: List[dict],
    suggestions_rows: List[dict],
    sim_matrix: np.ndarray,
    cm_counts: np.ndarray,
    pred_labels: List[str],
    stats: dict,
    data_logs: List[str],
) -> None:
    wb = openpyxl.Workbook()

    # =========================================================================
    # SHEET 1: Summary
    # =========================================================================
    ws_sum = wb.active
    ws_sum.title = "Summary"
    ws_sum.views.sheetView[0].showGridLines = True

    ws_sum["A1"] = "BÁO CÁO ĐÁNH GIÁ HIỆU SUẤT NHẬN DIỆN HÌNH ẢNH GIÀY BẰNG CLIP ViT-B/16"
    ws_sum["A1"].font = TITLE_FONT
    ws_sum.merge_cells("A1:H1")
    ws_sum.row_dimensions[1].height = 30

    # --- A. Thong tin du lieu ---
    ws_sum["A3"] = "A. THÔNG TIN DỮ LIỆU & CẤU HÌNH"
    ws_sum["A3"].font = SUBTITLE_FONT
    ws_sum["A4"] = "Thông số"
    ws_sum["B4"] = "Giá trị"
    ws_sum["C4"] = "Ghi chú"
    style_header_row(ws_sum, 4, 3)

    info_rows = [
        ("Mô hình AI", "CLIP ViT-B/16 (512 chiều) + RemBG (u2net)", "Tái sử dụng quy trình hiện tại của hệ thống", None),
        ("Ngưỡng tối thiểu (min_similarity)", min_sim, "Đọc từ config/PercentMatching.php", "0.00%"),
        ("Ngưỡng khớp hoàn toàn (high_similarity)", high_sim, "Đọc từ config/PercentMatching.php", "0.00%"),
        ("Tổng số sản phẩm hợp lệ", stats["total_products"], "Số cặp khớp giữa data_train và data_test", "#,##0"),
        ("Tổng số ảnh tham chiếu (data_train)", stats["total_train"], f"Ảnh bị loại: {stats['rejected_train']}", "#,##0"),
        ("Tổng số ảnh kiểm thử hợp lệ (data_test)", stats["total_test"], f"Ảnh bị loại: {stats['rejected_test']}", "#,##0"),
        ("Tổng số phép so sánh similarity", stats["total_comparisons"], f"{stats['total_test']} test × {stats['total_train']} train", "#,##0"),
    ]
    for idx, (k, v, note, fmt) in enumerate(info_rows, start=5):
        ws_sum.row_dimensions[idx].height = 20
        c1 = ws_sum.cell(row=idx, column=1, value=k)
        c2 = ws_sum.cell(row=idx, column=2, value=v)
        c3 = ws_sum.cell(row=idx, column=3, value=note)
        for c in (c1, c2, c3):
            c.font = REGULAR_FONT
            c.border = THIN_BORDER
            c.alignment = Alignment(horizontal="left", vertical="center")
        if isinstance(v, (int, float)):
            c2.alignment = Alignment(horizontal="right", vertical="center")
        if fmt:
            c2.number_format = fmt

    # --- B. Thong ke theo nguong similarity ---
    ws_sum["A13"] = "B. THỐNG KÊ MỨC ĐỘ NHẬN DIỆN THEO NGƯỠNG SIMILARITY (THEO KẾT QUẢ CAO NHẤT)"
    ws_sum["A13"].font = SUBTITLE_FONT
    for col_i, h in enumerate(["Nhóm kết quả", "Điều kiện", "Số lượng", "Tỷ lệ"], start=1):
        ws_sum.cell(row=14, column=col_i, value=h)
    style_header_row(ws_sum, 14, 4)

    group_rows = [
        ("Khớp hoàn toàn", f"≥ {high_sim*100:.0f}%", stats["group_high"], stats["group_high_rate"]),
        ("Sản phẩm gợi ý", f"{min_sim*100:.0f}% – dưới {high_sim*100:.0f}%", stats["group_suggest"], stats["group_suggest_rate"]),
        ("Không có kết quả phù hợp", f"< {min_sim*100:.0f}%", stats["group_none"], stats["group_none_rate"]),
        ("Tổng cộng", "", stats["total_test"], 1.0),
    ]
    for idx, (g_name, cond, cnt, rate) in enumerate(group_rows, start=15):
        ws_sum.row_dimensions[idx].height = 20
        is_total = g_name == "Tổng cộng"
        for col_i, val in enumerate([g_name, cond, cnt, rate], start=1):
            cell = ws_sum.cell(row=idx, column=col_i, value=val)
            cell.font = BOLD_FONT if is_total else REGULAR_FONT
            cell.border = THIN_BORDER
            if is_total:
                cell.fill = SUBHEADER_FILL
            cell.alignment = Alignment(horizontal="right" if col_i >= 3 else "left", vertical="center")
        ws_sum.cell(row=idx, column=3).number_format = "#,##0"
        ws_sum.cell(row=idx, column=4).number_format = "0.00%"

    # --- C. Thong ke do chinh xac ---
    ws_sum["A20"] = "C. THỐNG KÊ ĐỘ CHÍNH XÁC NHẬN DIỆN"
    ws_sum["A20"].font = SUBTITLE_FONT
    for col_i, h in enumerate(["Chỉ số", "Giá trị", "Giải thích"], start=1):
        ws_sum.cell(row=21, column=col_i, value=h)
    style_header_row(ws_sum, 21, 3)

    acc_rows = [
        ("Nhận diện đúng", stats["correct_count"], "Mã dự đoán trùng mã thực tế và ≥ ngưỡng tối thiểu", "#,##0", CORRECT_FILL),
        ("Nhận diện sai", stats["wrong_count"], "Mã dự đoán khác mã thực tế nhưng ≥ ngưỡng tối thiểu", "#,##0", WRONG_FILL if stats["wrong_count"] > 0 else None),
        ("Không nhận diện được", stats["unknown_count"], "Similarity cao nhất < ngưỡng tối thiểu", "#,##0", SUGGEST_FILL if stats["unknown_count"] > 0 else None),
        ("Accuracy", stats["accuracy"], "Nhận diện đúng / Tổng ảnh kiểm thử hợp lệ", "0.00%", CORRECT_FILL),
        ("Error Rate", stats["error_rate"], "(Nhận diện sai + Không nhận diện) / Tổng ảnh kiểm thử hợp lệ", "0.00%", WRONG_FILL if stats["error_rate"] > 0 else None),
    ]
    for idx, (k, v, desc, fmt, fill) in enumerate(acc_rows, start=22):
        ws_sum.row_dimensions[idx].height = 20
        c1 = ws_sum.cell(row=idx, column=1, value=k)
        c2 = ws_sum.cell(row=idx, column=2, value=v)
        c3 = ws_sum.cell(row=idx, column=3, value=desc)
        for c in (c1, c2, c3):
            c.font = BOLD_FONT if k in ("Accuracy", "Error Rate") else REGULAR_FONT
            c.border = THIN_BORDER
            if fill:
                c.fill = fill
        c1.alignment = Alignment(horizontal="left", vertical="center")
        c2.alignment = Alignment(horizontal="right", vertical="center")
        c3.alignment = Alignment(horizontal="left", vertical="center")
        c2.number_format = fmt

    # --- D. Thong ke danh sach goi y & Do tuong dong ---
    ws_sum["A28"] = "D. THỐNG KÊ DANH SÁCH GỢI Ý & ĐỘ TƯƠNG ĐỒNG"
    ws_sum["A28"].font = SUBTITLE_FONT
    for col_i, h in enumerate(["Chỉ số", "Giá trị", "Ghi chú"], start=1):
        ws_sum.cell(row=29, column=col_i, value=h)
    style_header_row(ws_sum, 29, 3)

    sug_rows = [
        ("Tổng số lượt sản phẩm được gợi ý (≥ 80%)", stats["total_suggestion_hits"], "Tính trên toàn bộ cặp test-train đạt ≥ 80%", "#,##0"),
        ("Số ảnh test có ít nhất 1 sản phẩm gợi ý", stats["tests_with_suggestions"], f"Trên tổng {stats['total_test']} ảnh kiểm thử", "#,##0"),
        ("Số sản phẩm gợi ý trung bình / ảnh test", stats["avg_suggestions_per_test"], "Tổng lượt gợi ý / Tổng ảnh kiểm thử", "0.00"),
        ("Số lượt sản phẩm đạt ≥ 95%", stats["total_high_hits"], "Tổng lượt cặp test-train đạt ≥ 95%", "#,##0"),
        ("Similarity TB cùng sản phẩm", stats["same_sim_mean"], f"Min: {stats['same_sim_min']*100:.2f}% | Max: {stats['same_sim_max']*100:.2f}%", "0.00%"),
        ("Similarity TB khác sản phẩm", stats["diff_sim_mean"], f"Min: {stats['diff_sim_min']*100:.2f}% | Max: {stats['diff_sim_max']*100:.2f}%", "0.00%"),
        ("Thời gian xử lý TB / ảnh (s)", stats["avg_total_time"], f"RemBG: {stats['avg_rembg_time']:.3f}s | CLIP: {stats['avg_clip_time']:.3f}s", "0.000"),
    ]
    for idx, (k, v, desc, fmt) in enumerate(sug_rows, start=30):
        ws_sum.row_dimensions[idx].height = 20
        c1 = ws_sum.cell(row=idx, column=1, value=k)
        c2 = ws_sum.cell(row=idx, column=2, value=v)
        c3 = ws_sum.cell(row=idx, column=3, value=desc)
        for c in (c1, c2, c3):
            c.font = REGULAR_FONT
            c.border = THIN_BORDER
        c1.alignment = Alignment(horizontal="left", vertical="center")
        c2.alignment = Alignment(horizontal="right", vertical="center")
        c3.alignment = Alignment(horizontal="left", vertical="center")
        c2.number_format = fmt

    # Bang du lieu phuc vu Bieu do 3 (Phan bo Similarity) & Bieu do 4 (Cung vs Khac SP)
    ws_sum["A38"] = "E. DỮ LIỆU PHÂN BỐ SIMILARITY (KẾT QUẢ CAO NHẤT)"
    ws_sum["A38"].font = SUBTITLE_FONT
    ws_sum["A39"] = "Khoảng Similarity"
    ws_sum["B39"] = "Số ảnh kiểm thử"
    style_header_row(ws_sum, 39, 2)

    bin_labels = ["Dưới 80%", "80% – dưới 85%", "85% – dưới 90%", "90% – dưới 95%", "95% – 100%"]
    for idx, (lbl, cnt) in enumerate(zip(bin_labels, stats["sim_bins"]), start=40):
        ws_sum.cell(row=idx, column=1, value=lbl).border = THIN_BORDER
        c_cnt = ws_sum.cell(row=idx, column=2, value=cnt)
        c_cnt.border = THIN_BORDER
        c_cnt.number_format = "#,##0"

    ws_sum["A46"] = "Loại cặp ảnh"
    ws_sum["B46"] = "Similarity trung bình"
    style_header_row(ws_sum, 46, 2)
    ws_sum.cell(row=47, column=1, value="Cùng sản phẩm").border = THIN_BORDER
    c_same = ws_sum.cell(row=47, column=2, value=stats["same_sim_mean"])
    c_same.border = THIN_BORDER
    c_same.number_format = "0.00%"
    ws_sum.cell(row=48, column=1, value="Khác sản phẩm").border = THIN_BORDER
    c_diff = ws_sum.cell(row=48, column=2, value=stats["diff_sim_mean"])
    c_diff.border = THIN_BORDER
    c_diff.number_format = "0.00%"

    # --- 4 BIEU DO TREN SUMMARY (ben phai cot F) ---
    # Bieu do 1: Doughnut phan bo muc do nhan dien (3 nhom nguong)
    ch1 = DoughnutChart()
    ch1.title = "Biểu đồ 1: Phân bố mức độ nhận diện theo ngưỡng"
    ch1.add_data(Reference(ws_sum, min_col=3, min_row=14, max_row=17), titles_from_data=True)
    ch1.set_categories(Reference(ws_sum, min_col=1, min_row=15, max_row=17))
    ch1.dataLabels = DataLabelList()
    ch1.dataLabels.showPercent = True
    ch1.dataLabels.showVal = True
    ch1.width = 14
    ch1.height = 8.5
    ws_sum.add_chart(ch1, "F3")

    # Bieu do 2: Cot ket qua dung / sai / khong nhan dien
    ch2 = BarChart()
    ch2.title = "Biểu đồ 2: Kết quả nhận diện Đúng / Sai / Không nhận diện"
    ch2.y_axis.title = "Số lượng ảnh"
    ch2.legend = None
    ch2.add_data(Reference(ws_sum, min_col=2, min_row=21, max_row=24), titles_from_data=True)
    ch2.set_categories(Reference(ws_sum, min_col=1, min_row=22, max_row=24))
    ch2.dataLabels = DataLabelList()
    ch2.dataLabels.showVal = True
    ch2.width = 14
    ch2.height = 8.5
    ws_sum.add_chart(ch2, "F19")

    # Bieu do 3: Phan bo Similarity theo 5 khoang
    ch3 = BarChart()
    ch3.title = "Biểu đồ 3: Phân bố Similarity cao nhất theo khoảng"
    ch3.y_axis.title = "Số ảnh kiểm thử"
    ch3.legend = None
    ch3.add_data(Reference(ws_sum, min_col=2, min_row=39, max_row=44), titles_from_data=True)
    ch3.set_categories(Reference(ws_sum, min_col=1, min_row=40, max_row=44))
    ch3.dataLabels = DataLabelList()
    ch3.dataLabels.showVal = True
    ch3.width = 14
    ch3.height = 8.5
    ws_sum.add_chart(ch3, "F35")

    # Bieu do 4: So sanh Similarity cung san pham vs khac san pham
    ch4 = BarChart()
    ch4.title = "Biểu đồ 4: Similarity TB cùng sản phẩm vs khác sản phẩm"
    ch4.y_axis.title = "Cosine Similarity"
    ch4.legend = None
    ch4.add_data(Reference(ws_sum, min_col=2, min_row=46, max_row=48), titles_from_data=True)
    ch4.set_categories(Reference(ws_sum, min_col=1, min_row=47, max_row=48))
    ch4.dataLabels = DataLabelList()
    ch4.dataLabels.showVal = True
    ch4.width = 14
    ch4.height = 8.5
    ws_sum.add_chart(ch4, "N3")

    if data_logs:
        log_r = 50
        ws_sum.cell(row=log_r, column=1, value="Nhật ký kiểm tra dữ liệu").font = SUBTITLE_FONT
        for i, msg in enumerate(data_logs, start=1):
            ws_sum.cell(row=log_r + i, column=1, value=msg).font = REGULAR_FONT

    ws_sum.column_dimensions["A"].width = 42
    ws_sum.column_dimensions["B"].width = 24
    ws_sum.column_dimensions["C"].width = 46
    ws_sum.column_dimensions["D"].width = 14

    # =========================================================================
    # SHEET 2: Recognition_Detail (10 cot + Bang danh sach san pham goi y)
    # =========================================================================
    ws_det = wb.create_sheet("Recognition_Detail")
    ws_det.freeze_panes = "A2"

    det_headers = [
        "Mã sản phẩm thực tế",
        "Ảnh kiểm thử",
        "Ảnh tham chiếu được AI lựa chọn",
        "Mã sản phẩm AI lựa chọn",
        "Similarity cao nhất",
        "Nhóm phân loại",
        "Kết quả đúng/sai",
        "Similarity với sản phẩm đúng",
        "Số sản phẩm được gợi ý",
        "Thời gian xử lý (s)",
    ]
    for c_idx, h in enumerate(det_headers, start=1):
        ws_det.cell(row=1, column=c_idx, value=h)
    style_header_row(ws_det, 1, len(det_headers))

    det_widths = [18, 16, 16, 20, 18, 22, 20, 22, 20, 18]
    for c_idx, w in enumerate(det_widths, start=1):
        ws_det.column_dimensions[get_column_letter(c_idx)].width = w

    for idx, item in enumerate(details, start=2):
        ws_det.row_dimensions[idx].height = 68

        ws_det.add_image(make_excel_thumbnail(item["test_path"], max_size=78), f"B{idx}")
        ws_det.add_image(make_excel_thumbnail(item["pred_train_path"], max_size=78), f"C{idx}")

        row_vals = {
            1: item["true_code"],
            4: item["pred_code"],
            5: item["best_sim"],
            6: item["sim_group"],
            7: item["status"],
            8: item["true_sim"],
            9: item["suggestion_count"],
            10: item["total_time"],
        }
        for c_idx in range(1, 11):
            cell = ws_det.cell(row=idx, column=c_idx)
            if c_idx in row_vals:
                cell.value = row_vals[c_idx]
            cell.font = REGULAR_FONT
            cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
            cell.border = THIN_BORDER

        ws_det.cell(row=idx, column=5).number_format = "0.00%"
        ws_det.cell(row=idx, column=8).number_format = "0.00%"
        ws_det.cell(row=idx, column=9).number_format = "#,##0"
        ws_det.cell(row=idx, column=10).number_format = "0.000"

        # To mau nhom phan loai (cot 6)
        grp_cell = ws_det.cell(row=idx, column=6)
        if item["sim_group"] == "Khớp hoàn toàn":
            grp_cell.fill = CORRECT_FILL
            grp_cell.font = CORRECT_FONT
        elif item["sim_group"] == "Sản phẩm gợi ý":
            grp_cell.fill = SUGGEST_FILL
            grp_cell.font = SUGGEST_FONT
        else:
            grp_cell.fill = UNKNOWN_FILL
            grp_cell.font = BOLD_FONT

        # To mau ket qua dung/sai (cot 7)
        st_cell = ws_det.cell(row=idx, column=7)
        if item["status"] == "Nhận diện đúng":
            st_cell.fill = CORRECT_FILL
            st_cell.font = CORRECT_FONT
        elif item["status"] == "Nhận diện sai":
            st_cell.fill = WRONG_FILL
            st_cell.font = WRONG_FONT
            ws_det.cell(row=idx, column=4).fill = WRONG_FILL
            ws_det.cell(row=idx, column=4).font = WRONG_FONT
        else:
            st_cell.fill = UNKNOWN_FILL
            st_cell.font = WRONG_FONT

    ws_det.auto_filter.ref = f"A1:J{len(details) + 1}"

    # --- Bang phu: Danh sach san pham goi y (>= 80%) ---
    sug_start = len(details) + 4
    ws_det.cell(
        row=sug_start,
        column=1,
        value=f"DANH SÁCH SẢN PHẨM GỢI Ý (ĐẠT NGƯỠNG ≥ {min_sim*100:.0f}%) — SẮP XẾP THEO SIMILARITY GIẢM DẦN",
    ).font = SUBTITLE_FONT

    sug_headers = [
        "Mã ảnh kiểm thử",
        "Mã sản phẩm gợi ý",
        "Ảnh sản phẩm gợi ý",
        "Similarity",
        "Nhóm phân loại",
        "Trùng mã thực tế?",
    ]
    for c_idx, h in enumerate(sug_headers, start=1):
        ws_det.cell(row=sug_start + 1, column=c_idx, value=h)
    style_header_row(ws_det, sug_start + 1, len(sug_headers))

    for offset, s_item in enumerate(suggestions_rows, start=2):
        r = sug_start + offset
        ws_det.row_dimensions[r].height = 60
        ws_det.add_image(make_excel_thumbnail(s_item["train_path"], max_size=68), f"C{r}")

        vals = {
            1: s_item["test_code"],
            2: s_item["train_code"],
            4: s_item["similarity"],
            5: s_item["sim_group"],
            6: "Có" if s_item["is_match"] else "Không",
        }
        for c_idx in range(1, 7):
            cell = ws_det.cell(row=r, column=c_idx)
            if c_idx in vals:
                cell.value = vals[c_idx]
            cell.font = REGULAR_FONT
            cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
            cell.border = THIN_BORDER
        ws_det.cell(row=r, column=4).number_format = "0.00%"
        match_cell = ws_det.cell(row=r, column=6)
        if s_item["is_match"]:
            match_cell.fill = CORRECT_FILL
            match_cell.font = CORRECT_FONT

    # =========================================================================
    # SHEET 3: Similarity_Matrix
    # =========================================================================
    ws_sim = wb.create_sheet("Similarity_Matrix")
    ws_sim.freeze_panes = "B3"

    ws_sim["A1"] = "Chú giải: Color Scale (Đỏ → Vàng → Xanh) thể hiện mức Similarity | Viền xanh đậm = Cặp cùng sản phẩm | Chữ in đậm = Cao nhất hàng (viền đỏ nếu nhầm)"
    ws_sim["A1"].font = SUBTITLE_FONT
    ws_sim.row_dimensions[1].height = 22

    ws_sim.cell(row=2, column=1, value="Test \\ Train")
    for j, code in enumerate(product_codes, start=2):
        ws_sim.cell(row=2, column=j, value=code)
    style_header_row(ws_sim, 2, len(product_codes) + 1)

    for i, test_code in enumerate(product_codes):
        r = i + 3
        ws_sim.row_dimensions[r].height = 20
        hdr = ws_sim.cell(row=r, column=1, value=test_code)
        hdr.fill = SUBHEADER_FILL
        hdr.font = BOLD_FONT
        hdr.alignment = Alignment(horizontal="center", vertical="center")
        hdr.border = THIN_BORDER

        best_j = int(np.argmax(sim_matrix[i]))
        for j in range(len(product_codes)):
            c = j + 2
            cell = ws_sim.cell(row=r, column=c, value=float(sim_matrix[i, j]))
            cell.number_format = "0.00%"
            cell.alignment = Alignment(horizontal="center", vertical="center")
            cell.font = BOLD_FONT if j == best_j else REGULAR_FONT
            if i == j:
                cell.border = DIAG_BORDER
            elif j == best_j:
                cell.border = BEST_WRONG_BORDER
            else:
                cell.border = THIN_BORDER

    last_col_letter = get_column_letter(len(product_codes) + 1)
    last_row_sim = len(product_codes) + 2
    ws_sim.conditional_formatting.add(
        f"B3:{last_col_letter}{last_row_sim}",
        ColorScaleRule(
            start_type="num", start_value=0.60, start_color="F8696B",
            mid_type="num", mid_value=0.80, mid_color="FFEB84",
            end_type="num", end_value=1.00, end_color="63BE7B",
        ),
    )

    ws_sim.column_dimensions["A"].width = 14
    for j in range(2, len(product_codes) + 2):
        ws_sim.column_dimensions[get_column_letter(j)].width = 10

    # =========================================================================
    # SHEET 4: Confusion_Matrix (co Tong hang, Tong cot, ColorScale)
    # =========================================================================
    ws_cm = wb.create_sheet("Confusion_Matrix")
    ws_cm.freeze_panes = "B2"

    total_col_idx = len(pred_labels) + 2
    ws_cm.cell(row=1, column=1, value="Thực tế \\ Dự đoán")
    for j, lbl in enumerate(pred_labels, start=2):
        ws_cm.cell(row=1, column=j, value=lbl)
    ws_cm.cell(row=1, column=total_col_idx, value="Tổng hàng")
    style_header_row(ws_cm, 1, len(pred_labels) + 2)

    for i, true_code in enumerate(product_codes):
        r = i + 2
        ws_cm.row_dimensions[r].height = 20
        hdr = ws_cm.cell(row=r, column=1, value=true_code)
        hdr.fill = SUBHEADER_FILL
        hdr.font = BOLD_FONT
        hdr.alignment = Alignment(horizontal="center", vertical="center")
        hdr.border = THIN_BORDER

        for j, pred_lbl in enumerate(pred_labels):
            c = j + 2
            cnt = int(cm_counts[i, j])
            cell = ws_cm.cell(row=r, column=c, value=cnt)
            cell.alignment = Alignment(horizontal="center", vertical="center")
            cell.border = DIAG_BORDER if pred_lbl == true_code else THIN_BORDER
            cell.font = BOLD_FONT if cnt > 0 else REGULAR_FONT
            if cnt > 0:
                if pred_lbl == true_code:
                    cell.fill = CORRECT_FILL
                    cell.font = CORRECT_FONT
                elif pred_lbl == "Không nhận diện":
                    cell.fill = UNKNOWN_FILL
                    cell.font = WRONG_FONT
                else:
                    cell.fill = WRONG_FILL
                    cell.font = WRONG_FONT

        row_sum_cell = ws_cm.cell(row=r, column=total_col_idx, value=int(np.sum(cm_counts[i, :])))
        row_sum_cell.fill = SUBHEADER_FILL
        row_sum_cell.font = BOLD_FONT
        row_sum_cell.alignment = Alignment(horizontal="center", vertical="center")
        row_sum_cell.border = THIN_BORDER

    # Dong Tong cot
    sum_row_idx = len(product_codes) + 2
    ws_cm.row_dimensions[sum_row_idx].height = 22
    c_lbl = ws_cm.cell(row=sum_row_idx, column=1, value="Tổng cột")
    c_lbl.fill = SUBHEADER_FILL
    c_lbl.font = BOLD_FONT
    c_lbl.alignment = Alignment(horizontal="center", vertical="center")
    c_lbl.border = THIN_BORDER

    for j in range(len(pred_labels)):
        c = j + 2
        cell = ws_cm.cell(row=sum_row_idx, column=c, value=int(np.sum(cm_counts[:, j])))
        cell.fill = SUBHEADER_FILL
        cell.font = BOLD_FONT
        cell.alignment = Alignment(horizontal="center", vertical="center")
        cell.border = THIN_BORDER

    grand_cell = ws_cm.cell(row=sum_row_idx, column=total_col_idx, value=int(np.sum(cm_counts)))
    grand_cell.fill = HEADER_FILL
    grand_cell.font = HEADER_FONT
    grand_cell.alignment = Alignment(horizontal="center", vertical="center")
    grand_cell.border = THIN_BORDER

    ws_cm.column_dimensions["A"].width = 18
    for j in range(2, len(pred_labels) + 2):
        ws_cm.column_dimensions[get_column_letter(j)].width = 16 if pred_labels[j - 2] == "Không nhận diện" else 10
    ws_cm.column_dimensions[get_column_letter(total_col_idx)].width = 12

    # Bang phu: Cac cap bi nham lan
    confused = [d for d in details if d["status"] == "Nhận diện sai"]
    conf_start = sum_row_idx + 2
    ws_cm.cell(row=conf_start, column=1, value="Thống kê các cặp sản phẩm bị nhận diện nhầm").font = SUBTITLE_FONT
    conf_headers = ["Mã thực tế", "Mã bị nhầm thành", "Similarity nhầm", "Similarity đúng", "Nhóm phân loại"]
    for c_idx, h in enumerate(conf_headers, start=1):
        ws_cm.cell(row=conf_start + 1, column=c_idx, value=h)
    style_header_row(ws_cm, conf_start + 1, len(conf_headers))

    if confused:
        for offset, d in enumerate(confused, start=2):
            rr = conf_start + offset
            vals = [d["true_code"], d["pred_code"], d["best_sim"], d["true_sim"], d["sim_group"]]
            for c_idx, v in enumerate(vals, start=1):
                cell = ws_cm.cell(row=rr, column=c_idx, value=v)
                cell.border = THIN_BORDER
                cell.alignment = Alignment(horizontal="center", vertical="center")
                if c_idx in (3, 4):
                    cell.number_format = "0.00%"
    else:
        ws_cm.cell(row=conf_start + 2, column=1, value="Không có trường hợp nhận diện nhầm sản phẩm.").font = CORRECT_FONT

    # =========================================================================
    # SHEET 5: Performance (co Min, Max, Tong, Bieu do cot)
    # =========================================================================
    ws_perf = wb.create_sheet("Performance")
    ws_perf.freeze_panes = "A2"

    perf_headers = [
        "Mã sản phẩm",
        "Thời gian RemBG (s)",
        "Thời gian trích xuất vector (s)",
        "Thời gian so sánh vector (s)",
        "Tổng thời gian xử lý (s)",
    ]
    for c_idx, h in enumerate(perf_headers, start=1):
        ws_perf.cell(row=1, column=c_idx, value=h)
    style_header_row(ws_perf, 1, len(perf_headers))

    for idx, item in enumerate(details, start=2):
        ws_perf.row_dimensions[idx].height = 20
        vals = [
            item["true_code"],
            item["rembg_time"],
            item["clip_time"],
            item["compare_time"],
            item["total_time"],
        ]
        for c_idx, v in enumerate(vals, start=1):
            cell = ws_perf.cell(row=idx, column=c_idx, value=v)
            cell.font = REGULAR_FONT
            cell.border = THIN_BORDER
            cell.alignment = Alignment(horizontal="center", vertical="center")
            if c_idx in (2, 3, 5):
                cell.number_format = "0.000"
            elif c_idx == 4:
                cell.number_format = "0.000000"

    summary_perf_rows = [
        ("Trung bình", stats["avg_rembg_time"], stats["avg_clip_time"], stats["avg_compare_time"], stats["avg_total_time"]),
        ("Nhanh nhất (Min)", stats["min_rembg_time"], stats["min_clip_time"], stats["min_compare_time"], stats["min_total_time"]),
        ("Chậm nhất (Max)", stats["max_rembg_time"], stats["max_clip_time"], stats["max_compare_time"], stats["max_total_time"]),
        ("Tổng toàn bộ bộ kiểm thử", stats["sum_rembg_time"], stats["sum_clip_time"], stats["sum_compare_time"], stats["sum_total_time"]),
    ]
    base_perf_row = len(details) + 2
    for offset, row_tuple in enumerate(summary_perf_rows):
        r = base_perf_row + offset
        ws_perf.row_dimensions[r].height = 22
        for c_idx, v in enumerate(row_tuple, start=1):
            cell = ws_perf.cell(row=r, column=c_idx, value=v)
            cell.font = BOLD_FONT
            cell.fill = SUBHEADER_FILL
            cell.border = THIN_BORDER
            cell.alignment = Alignment(horizontal="left" if c_idx == 1 else "center", vertical="center")
            if c_idx in (2, 3, 5):
                cell.number_format = "0.000"
            elif c_idx == 4:
                cell.number_format = "0.000000"

    # Bang nho phuc vu bieu do cot thoi gian trung binh tung cong doan
    chart_tbl_r = base_perf_row + 6
    ws_perf.cell(row=chart_tbl_r, column=1, value="Công đoạn").font = HEADER_FONT
    ws_perf.cell(row=chart_tbl_r, column=2, value="Thời gian TB (s)").font = HEADER_FONT
    style_header_row(ws_perf, chart_tbl_r, 2)
    stage_avgs = [
        ("Tách nền RemBG", stats["avg_rembg_time"]),
        ("Trích xuất CLIP", stats["avg_clip_time"]),
        ("So sánh vector", stats["avg_compare_time"]),
    ]
    for offset, (s_name, s_val) in enumerate(stage_avgs, start=1):
        rr = chart_tbl_r + offset
        ws_perf.cell(row=rr, column=1, value=s_name).border = THIN_BORDER
        cv = ws_perf.cell(row=rr, column=2, value=s_val)
        cv.border = THIN_BORDER
        cv.number_format = "0.0000"

    ch_perf = BarChart()
    ch_perf.title = "Thời gian xử lý trung bình từng công đoạn (giây)"
    ch_perf.y_axis.title = "Giây (s)"
    ch_perf.legend = None
    ch_perf.add_data(Reference(ws_perf, min_col=2, min_row=chart_tbl_r, max_row=chart_tbl_r + 3), titles_from_data=True)
    ch_perf.set_categories(Reference(ws_perf, min_col=1, min_row=chart_tbl_r + 1, max_row=chart_tbl_r + 3))
    ch_perf.dataLabels = DataLabelList()
    ch_perf.dataLabels.showVal = True
    ch_perf.width = 14
    ch_perf.height = 8.5
    ws_perf.add_chart(ch_perf, "G2")

    perf_widths = [24, 22, 28, 28, 24]
    for c_idx, w in enumerate(perf_widths, start=1):
        ws_perf.column_dimensions[get_column_letter(c_idx)].width = w
    ws_perf.auto_filter.ref = f"A1:E{len(details) + 1}"

    # =========================================================================
    # SHEET 6: Explanation
    # =========================================================================
    ws_exp = wb.create_sheet("Explanation")
    ws_exp.views.sheetView[0].showGridLines = True

    ws_exp["A1"] = "GIẢI THÍCH THUẬT NGỮ, CHỈ SỐ VÀ HƯỚNG DẪN ĐỌC BÁO CÁO"
    ws_exp["A1"].font = TITLE_FONT
    ws_exp.merge_cells("A1:C1")
    ws_exp.row_dimensions[1].height = 30

    ws_exp["A3"] = "1. GIẢI THÍCH CÁC THUẬT NGỮ VÀ CHỈ SỐ"
    ws_exp["A3"].font = SUBTITLE_FONT
    for c_idx, h in enumerate(["STT", "Thuật ngữ / Chỉ số", "Giải thích dễ hiểu"], start=1):
        ws_exp.cell(row=4, column=c_idx, value=h)
    style_header_row(ws_exp, 4, 3)

    terms = [
        ("1", "Similarity", "Điểm tương đồng giữa hai vector ảnh được trích xuất bằng CLIP. Similarity càng cao thì hai ảnh càng giống nhau theo không gian biểu diễn của mô hình."),
        ("2", "Cosine Similarity", "Phương pháp đo mức độ tương đồng giữa hai vector thông qua cosine của góc giữa chúng (giá trị càng gần 100% thì hai ảnh càng giống nhau)."),
        ("3", "Embedding 512 chiều", "Vector đặc trưng gồm 512 giá trị số thực được CLIP ViT-B/16 trích xuất từ hình ảnh, dùng để biểu diễn đặc điểm đôi giày dưới dạng số."),
        ("4", f"Min Similarity = {min_sim*100:.0f}%", "Ngưỡng tối thiểu để sản phẩm được đưa vào danh sách gợi ý theo cấu hình hiện tại (config/PercentMatching.php). Dưới mức này được xem là không phù hợp."),
        ("5", f"High Similarity = {high_sim*100:.0f}%", "Ngưỡng để sản phẩm được xem là khớp hoàn toàn theo cấu hình hiện tại. Lưu ý: vẫn phải đối chiếu mã thực tế để xác định nhận diện đúng hay sai."),
        ("6", "Accuracy", "Tỷ lệ ảnh được hệ thống nhận diện đúng sản phẩm thực tế (và đạt ngưỡng tối thiểu) trên tổng số ảnh kiểm thử hợp lệ."),
        ("7", "Error Rate", "Tỷ lệ ảnh nhận diện sai hoặc không nhận diện được trên tổng số ảnh kiểm thử hợp lệ. Tổng Accuracy + Error Rate luôn bằng 100%."),
        ("8", "Confusion Matrix", "Ma trận thể hiện sự đối chiếu giữa sản phẩm thực tế (hàng) và sản phẩm AI dự đoán (cột). Các ô trên đường chéo là nhận diện đúng, ngoài đường chéo là nhầm lẫn."),
        ("9", "Similarity Matrix", "Ma trận thể hiện điểm tương đồng giữa từng ảnh kiểm thử (hàng) với toàn bộ ảnh tham chiếu (cột), giúp giải thích vì sao AI chọn sản phẩm đó."),
        ("10", "Performance", "Thời gian xử lý thực tế của từng công đoạn (tách nền RemBG, trích xuất vector CLIP, so sánh vector) sau khi đã nạp và warm-up mô hình."),
    ]
    for idx, (stt, term, desc) in enumerate(terms, start=5):
        ws_exp.row_dimensions[idx].height = 34
        c1 = ws_exp.cell(row=idx, column=1, value=stt)
        c2 = ws_exp.cell(row=idx, column=2, value=term)
        c3 = ws_exp.cell(row=idx, column=3, value=desc)
        c1.alignment = Alignment(horizontal="center", vertical="center")
        c2.alignment = Alignment(horizontal="left", vertical="center", wrap_text=True)
        c3.alignment = Alignment(horizontal="left", vertical="center", wrap_text=True)
        c1.font = BOLD_FONT
        c2.font = BOLD_FONT
        c3.font = REGULAR_FONT
        for c in (c1, c2, c3):
            c.border = THIN_BORDER
            if idx % 2 == 1:
                c.fill = ROW_ALT_FILL

    ws_exp["A17"] = "2. HƯỚNG DẪN ĐỌC CÁC BIỂU ĐỒ TRONG BÁO CÁO"
    ws_exp["A17"].font = SUBTITLE_FONT
    for c_idx, h in enumerate(["STT", "Biểu đồ", "Ý nghĩa và cách đọc"], start=1):
        ws_exp.cell(row=18, column=c_idx, value=h)
    style_header_row(ws_exp, 18, 3)

    charts_exp = [
        ("1", "Biểu đồ phân bố mức độ nhận diện (Summary)", "Cho biết trong tổng số ảnh kiểm thử, tỷ lệ ảnh đạt Khớp hoàn toàn (≥ 95%), Sản phẩm gợi ý (80% – <95%) và Không có kết quả phù hợp (< 80%)."),
        ("2", "Biểu đồ nhận diện Đúng / Sai (Summary)", "Đánh giá trực tiếp khả năng tìm đúng sản phẩm thực tế của AI, phân biệt rõ giữa việc đạt similarity cao với việc nhận diện đúng sản phẩm."),
        ("3", "Biểu đồ phân bố Similarity (Summary)", "Cho biết điểm similarity cao nhất của các ảnh kiểm thử tập trung ở khoảng nào khi thay đổi phông nền, ánh sáng và góc chụp."),
        ("4", "Biểu đồ Similarity cùng SP vs khác SP (Summary)", "So sánh mức tương đồng trung bình của cặp cùng sản phẩm với cặp khác sản phẩm. Khoảng cách giữa 2 cột càng lớn thì khả năng phân biệt càng tốt."),
        ("5", "Biểu đồ thời gian xử lý (Performance)", "Cho biết công đoạn nào (RemBG, CLIP hay so sánh vector) tiêu tốn nhiều thời gian nhất trong một lần nhận diện thực tế."),
    ]
    for idx, (stt, cname, desc) in enumerate(charts_exp, start=19):
        ws_exp.row_dimensions[idx].height = 36
        c1 = ws_exp.cell(row=idx, column=1, value=stt)
        c2 = ws_exp.cell(row=idx, column=2, value=cname)
        c3 = ws_exp.cell(row=idx, column=3, value=desc)
        c1.alignment = Alignment(horizontal="center", vertical="center")
        c2.alignment = Alignment(horizontal="left", vertical="center", wrap_text=True)
        c3.alignment = Alignment(horizontal="left", vertical="center", wrap_text=True)
        c1.font = BOLD_FONT
        c2.font = BOLD_FONT
        c3.font = REGULAR_FONT
        for c in (c1, c2, c3):
            c.border = THIN_BORDER
            if idx % 2 == 1:
                c.fill = ROW_ALT_FILL

    ws_exp.column_dimensions["A"].width = 8
    ws_exp.column_dimensions["B"].width = 36
    ws_exp.column_dimensions["C"].width = 85

    os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
    wb.save(output_path)


def run_evaluation(test_dir: str, output_path: str) -> None:
    project_root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    configure_model_cache(project_root)

    train_dir = os.path.join(test_dir, "data_train")
    test_img_dir = os.path.join(test_dir, "data_test")
    if not os.path.isdir(train_dir):
        raise FileNotFoundError(f"Khong tim thay thu muc data_train: {train_dir}")
    if not os.path.isdir(test_img_dir):
        raise FileNotFoundError(f"Khong tim thay thu muc data_test: {test_img_dir}")

    min_sim, high_sim = read_system_thresholds(project_root)
    print("=== BAT DAU DANH GIA CLIP ViT-B/16 ===")
    print(f"Thu muc test    : {test_dir}")
    print(f"Cau hinh nguong : min_similarity={min_sim:.2f} ({min_sim*100:.0f}%), high_similarity={high_sim:.2f} ({high_sim*100:.0f}%)")

    # 1. Quet & kiem tra du lieu
    train_map, train_logs, rejected_train = scan_image_folder(train_dir, "data_train")
    test_map, test_logs, rejected_test = scan_image_folder(test_img_dir, "data_test")
    data_logs = train_logs + test_logs

    train_keys = set(train_map.keys())
    test_keys = set(test_map.keys())
    for k in sorted(train_keys - test_keys):
        data_logs.append(f"[DOI CHIEU] '{train_map[k][0]}' chi co trong data_train -> Bo qua.")
        rejected_train += 1
    for k in sorted(test_keys - train_keys):
        data_logs.append(f"[DOI CHIEU] '{test_map[k][0]}' chi co trong data_test -> Bo qua.")
        rejected_test += 1

    valid_keys = sorted(train_keys & test_keys)
    if not valid_keys:
        raise RuntimeError("Khong co cap anh hop le nao giua data_train va data_test!")

    product_codes = [train_map[k][0] for k in valid_keys]
    train_paths = {train_map[k][0]: train_map[k][1] for k in valid_keys}
    test_paths = {train_map[k][0]: test_map[k][1] for k in valid_keys}
    n = len(product_codes)

    print(f"So cap hop le   : {n} | Bi loai: train={rejected_train}, test={rejected_test}")
    for msg in data_logs:
        print(f"  ! {msg}")

    # 2. Nap model & Warm-up (KHONG tinh vao thoi gian do)
    print("\n--- Dang nap model CLIP ViT-B/16 & RemBG (u2net) + Warm-up ---")
    model = SentenceTransformer("clip-ViT-B-16")
    rembg_session = new_session("u2net")
    dummy_img = Image.new("RGB", (64, 64), (255, 255, 255))
    remove(dummy_img, session=rembg_session)
    model.encode(dummy_img)
    print("--- Warm-up hoan tat ---\n")

    # 3. Buoc 1: Trich xuat vector tham chieu
    print(f"[Buoc 1] Trich xuat vector cho {n} anh tham chieu (data_train)...")
    ref_vectors = []
    for code in product_codes:
        clean_img, _ = preprocess_with_rembg(train_paths[code], rembg_session)
        vec, _ = encode_clip(model, clean_img)
        ref_vectors.append(vec)
    ref_matrix = np.vstack(ref_vectors)

    # 4. Buoc 2-3: Danh gia tung anh kiem thu
    print(f"[Buoc 2-3] Danh gia {n} anh kiem thu (data_test)...")
    sim_matrix = np.zeros((n, n), dtype=np.float32)
    details: List[dict] = []
    suggestions_rows: List[dict] = []
    total_high_hits = 0

    for i, true_code in enumerate(product_codes):
        test_path = test_paths[true_code]
        clean_img, t_rembg = preprocess_with_rembg(test_path, rembg_session)
        q_vec, t_clip = encode_clip(model, clean_img)
        sims, t_compare = cosine_similarity_batch(q_vec, ref_matrix)
        t_total = t_rembg + t_clip + t_compare

        sim_matrix[i, :] = sims
        sorted_indices = np.argsort(sims)[::-1]
        best_idx = int(sorted_indices[0])
        best_sim = float(sims[best_idx])
        best_code = product_codes[best_idx]
        true_sim = float(sims[i])

        sim_group = classify_similarity_group(best_sim, min_sim, high_sim)

        if best_sim < min_sim:
            status = "Không nhận diện được"
            pred_code = "Không nhận diện"
        elif best_code == true_code:
            status = "Nhận diện đúng"
            pred_code = best_code
        else:
            status = "Nhận diện sai"
            pred_code = best_code

        # Luu toan bo san pham dat nguong >= min_sim (danh sach goi y)
        sug_count = 0
        for idx_j in sorted_indices:
            s_val = float(sims[idx_j])
            if s_val >= min_sim:
                sug_count += 1
                if s_val >= high_sim:
                    total_high_hits += 1
                t_code = product_codes[int(idx_j)]
                suggestions_rows.append(
                    {
                        "test_code": true_code,
                        "train_code": t_code,
                        "train_path": train_paths[t_code],
                        "similarity": s_val,
                        "sim_group": classify_similarity_group(s_val, min_sim, high_sim),
                        "is_match": t_code == true_code,
                    }
                )

        details.append(
            {
                "true_code": true_code,
                "pred_code": pred_code,
                "best_sim": best_sim,
                "true_sim": true_sim,
                "sim_group": sim_group,
                "status": status,
                "suggestion_count": sug_count,
                "test_path": test_path,
                "pred_train_path": train_paths[best_code],
                "rembg_time": t_rembg,
                "clip_time": t_clip,
                "compare_time": t_compare,
                "total_time": t_total,
            }
        )
        print(
            f"  [{i+1:02d}/{n:02d}] {true_code} -> {pred_code:15s} | "
            f"best={best_sim*100:6.2f}% | {sim_group:24s} | {status:20s} | goi_y={sug_count} | {t_total:.2f}s"
        )

    # 5. Tinh toan chi so & Confusion Matrix
    group_high = sum(1 for d in details if d["sim_group"] == "Khớp hoàn toàn")
    group_suggest = sum(1 for d in details if d["sim_group"] == "Sản phẩm gợi ý")
    group_none = sum(1 for d in details if d["sim_group"] == "Không có kết quả phù hợp")

    correct_count = sum(1 for d in details if d["status"] == "Nhận diện đúng")
    wrong_count = sum(1 for d in details if d["status"] == "Nhận diện sai")
    unknown_count = sum(1 for d in details if d["status"] == "Không nhận diện được")

    pred_labels = list(product_codes) + ["Không nhận diện"]
    label_to_col = {lbl: idx for idx, lbl in enumerate(pred_labels)}
    cm_counts = np.zeros((n, len(pred_labels)), dtype=int)
    for d in details:
        r_idx = product_codes.index(d["true_code"])
        c_lbl = "Không nhận diện" if d["status"] == "Không nhận diện được" else d["pred_code"]
        cm_counts[r_idx, label_to_col[c_lbl]] += 1

    # 5 khoang phan bo similarity cao nhat
    sim_bins = [0, 0, 0, 0, 0]
    for d in details:
        s = d["best_sim"]
        if s < 0.80:
            sim_bins[0] += 1
        elif s < 0.85:
            sim_bins[1] += 1
        elif s < 0.90:
            sim_bins[2] += 1
        elif s < 0.95:
            sim_bins[3] += 1
        else:
            sim_bins[4] += 1

    same_sims = np.diag(sim_matrix)
    diff_sims = sim_matrix[~np.eye(n, dtype=bool)]
    rembg_times = [d["rembg_time"] for d in details]
    clip_times = [d["clip_time"] for d in details]
    cmp_times = [d["compare_time"] for d in details]
    tot_times = [d["total_time"] for d in details]

    stats = {
        "total_products": n,
        "total_train": n,
        "total_test": n,
        "total_comparisons": n * n,
        "rejected_train": rejected_train,
        "rejected_test": rejected_test,
        "group_high": group_high,
        "group_suggest": group_suggest,
        "group_none": group_none,
        "group_high_rate": group_high / n,
        "group_suggest_rate": group_suggest / n,
        "group_none_rate": group_none / n,
        "correct_count": correct_count,
        "wrong_count": wrong_count,
        "unknown_count": unknown_count,
        "accuracy": correct_count / n,
        "error_rate": (wrong_count + unknown_count) / n,
        "total_suggestion_hits": len(suggestions_rows),
        "tests_with_suggestions": sum(1 for d in details if d["suggestion_count"] > 0),
        "avg_suggestions_per_test": len(suggestions_rows) / n,
        "total_high_hits": total_high_hits,
        "sim_bins": sim_bins,
        "same_sim_mean": float(np.mean(same_sims)),
        "same_sim_min": float(np.min(same_sims)),
        "same_sim_max": float(np.max(same_sims)),
        "diff_sim_mean": float(np.mean(diff_sims)),
        "diff_sim_min": float(np.min(diff_sims)),
        "diff_sim_max": float(np.max(diff_sims)),
        "avg_rembg_time": float(np.mean(rembg_times)),
        "min_rembg_time": float(np.min(rembg_times)),
        "max_rembg_time": float(np.max(rembg_times)),
        "sum_rembg_time": float(np.sum(rembg_times)),
        "avg_clip_time": float(np.mean(clip_times)),
        "min_clip_time": float(np.min(clip_times)),
        "max_clip_time": float(np.max(clip_times)),
        "sum_clip_time": float(np.sum(clip_times)),
        "avg_compare_time": float(np.mean(cmp_times)),
        "min_compare_time": float(np.min(cmp_times)),
        "max_compare_time": float(np.max(cmp_times)),
        "sum_compare_time": float(np.sum(cmp_times)),
        "avg_total_time": float(np.mean(tot_times)),
        "min_total_time": float(np.min(tot_times)),
        "max_total_time": float(np.max(tot_times)),
        "sum_total_time": float(np.sum(tot_times)),
    }

    # 6. Kiem tra tinh nhat quan (Muc 11)
    validate_consistency(n, stats, cm_counts, sim_matrix)

    # 7. Xuat bao cao Excel 6 sheet
    abs_output = os.path.abspath(output_path)
    build_excel_report(
        output_path=abs_output,
        min_sim=min_sim,
        high_sim=high_sim,
        product_codes=product_codes,
        train_paths=train_paths,
        details=details,
        suggestions_rows=suggestions_rows,
        sim_matrix=sim_matrix,
        cm_counts=cm_counts,
        pred_labels=pred_labels,
        stats=stats,
        data_logs=data_logs,
    )

    print("\n=== DANH GIA THANH CONG ===")
    print(f"File bao cao Excel        : {abs_output}")
    print(f"So san pham / anh hop le  : {n} (tong {n*n} phep so sanh)")
    print(f"Khop hoan toan (>= {high_sim*100:.0f}%)  : {group_high} ({stats['group_high_rate']*100:.2f}%)")
    print(f"San pham goi y ({min_sim*100:.0f}-<{high_sim*100:.0f}%) : {group_suggest} ({stats['group_suggest_rate']*100:.2f}%)")
    print(f"Khong co ket qua (< {min_sim*100:.0f}%)  : {group_none} ({stats['group_none_rate']*100:.2f}%)")
    print(f"Accuracy                  : {stats['accuracy']*100:.2f}% ({correct_count}/{n})")
    print(f"Error Rate                : {stats['error_rate']*100:.2f}% ({wrong_count + unknown_count}/{n})")
    print(f"Tong luot goi y (>= {min_sim*100:.0f}%)  : {stats['total_suggestion_hits']} (TB {stats['avg_suggestions_per_test']:.2f} SP/anh)")
    print(f"Thoi gian xu ly TB / anh  : {stats['avg_total_time']:.3f}s (RemBG={stats['avg_rembg_time']:.3f}s, CLIP={stats['avg_clip_time']:.3f}s)")


if __name__ == "__main__":
    default_root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    default_test_dir = os.path.join(default_root, "test")
    default_output = os.path.join(default_root, "ai_services", "evaluation_results", "evaluation_report.xlsx")

    parser = argparse.ArgumentParser(description="Danh gia hieu suat nhan dien giay bang CLIP ViT-B/16 + RemBG")
    parser.add_argument("--test-dir", default=default_test_dir, help="Duong dan thu muc test (chua data_train va data_test)")
    parser.add_argument("--output", default=default_output, help="Duong dan file Excel bao cao dau ra")
    args = parser.parse_args()

    run_evaluation(args.test_dir, args.output)
