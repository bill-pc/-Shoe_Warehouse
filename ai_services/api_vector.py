import base64
import io
import logging
import os
import warnings

from flask import Flask, jsonify, request
from PIL import Image
from rembg import new_session, remove
from sentence_transformers import SentenceTransformer

# Chặn log rác từ thư viện
os.environ['TF_CPP_MIN_LOG_LEVEL'] = '3'
warnings.filterwarnings("ignore")
logging.getLogger("transformers").setLevel(logging.ERROR)
logging.getLogger("sentence_transformers").setLevel(logging.ERROR)

# Tự động dùng thư mục models cạnh file hiện tại (không hardcode ổ đĩa)
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
LOCAL_MODELS_DIR = os.path.join(BASE_DIR, 'models')
os.makedirs(LOCAL_MODELS_DIR, exist_ok=True)
os.environ['SENTENCE_TRANSFORMERS_HOME'] = LOCAL_MODELS_DIR
os.environ['HUGGINGFACE_HUB_CACHE'] = LOCAL_MODELS_DIR

AI_API_KEY = os.environ.get('AI_API_KEY', '').strip()
AI_HOST = os.environ.get('AI_HOST', '0.0.0.0')
AI_PORT = int(os.environ.get('AI_PORT', '5000'))
MAX_UPLOAD_MB = 10
ALLOWED_EXTS = {'.jpg', '.jpeg', '.png', '.webp', '.jfif', '.bmp'}

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = MAX_UPLOAD_MB * 1024 * 1024

# 1. Nạp model CLIP ViT-B/16 (512 chiều)
print("--- AI ENGINE STARTING (clip-ViT-B-16) ---")
model = SentenceTransformer('clip-ViT-B-16')

# 2. Khởi tạo và WARM-UP model rembg (u2net)
print("--- LOADING & WARMING UP REMBG SESSION ---")
rembg_session = new_session("u2net")
try:
    dummy_img = Image.new("RGB", (16, 16), (255, 255, 255))
    remove(dummy_img, session=rembg_session)
    model.encode(dummy_img)
    print("OK: RemBG & CLIP da khoi dong va warm-up thanh cong!")
except Exception as e:
    print(f"WARN warm-up: {e}")

print(f"--- AI ENGINE READY ON {AI_HOST}:{AI_PORT} (API_KEY={'ENABLED' if AI_API_KEY else 'DISABLED'}) ---")


def _check_api_key():
    """Xác thực X-API-Key nếu biến môi trường AI_API_KEY được thiết lập."""
    if not AI_API_KEY:
        return True
    provided = request.headers.get('X-API-Key', '').strip()
    return provided == AI_API_KEY


def _remove_bg_pil(raw_img: Image.Image) -> Image.Image:
    """Resize tối đa 1024px -> tách nền RemBG -> ghép lên nền trắng RGB."""
    MAX_DIM = 1024
    if raw_img.width > MAX_DIM or raw_img.height > MAX_DIM:
        raw_img.thumbnail((MAX_DIM, MAX_DIM), Image.Resampling.LANCZOS)

    rgba = raw_img.convert("RGBA")
    nobg = remove(rgba, session=rembg_session)
    white_bg = Image.new("RGB", nobg.size, (255, 255, 255))
    white_bg.paste(nobg, mask=nobg.split()[3])
    return white_bg


def clean_and_remove_background_from_path(image_path: str) -> Image.Image:
    """Chế độ local XAMPP: mở ảnh từ đĩa, tách nền và ghi đè ảnh sạch."""
    try:
        raw_img = Image.open(image_path)
        white_bg = _remove_bg_pil(raw_img)
        ext = os.path.splitext(image_path)[1].lower()
        if ext == '.png':
            white_bg.save(image_path, "PNG")
        else:
            white_bg.save(image_path, "JPEG", quality=95)
        return white_bg
    except Exception as e:
        print(f"WARN rembg loi ({e}), dung anh goc thay the.")
        return Image.open(image_path).convert("RGB")


def clean_and_remove_background_from_bytes(image_bytes: bytes) -> Image.Image:
    """Chế độ remote (Render -> ngrok -> Laptop): xử lý hoàn toàn trong RAM."""
    try:
        raw_img = Image.open(io.BytesIO(image_bytes))
        return _remove_bg_pil(raw_img)
    except Exception as e:
        print(f"WARN rembg loi ({e}), dung anh goc thay the.")
        return Image.open(io.BytesIO(image_bytes)).convert("RGB")


@app.route('/health', methods=['GET'])
def health_check():
    return jsonify({
        "status": "ok",
        "model": "clip-ViT-B-16",
        "embedding_dimension": 512,
        "rembg": "u2net",
        "api_key_required": bool(AI_API_KEY),
    })


@app.route('/scan', methods=['POST'])
def scan_image():
    if not _check_api_key():
        return jsonify({"status": "error", "message": "Unauthorized: Invalid API Key"}), 401

    try:
        # Chế độ 1: Nhận file ảnh trực tiếp qua multipart/form-data (từ Render qua ngrok)
        if 'image' in request.files:
            file = request.files['image']
            if not file or not file.filename:
                return jsonify({"status": "error", "message": "Empty image file"}), 400

            ext = os.path.splitext(file.filename)[1].lower()
            if ext and ext not in ALLOWED_EXTS:
                return jsonify({"status": "error", "message": "Unsupported image format"}), 400

            image_bytes = file.read()
            if not image_bytes:
                return jsonify({"status": "error", "message": "Empty image payload"}), 400

            clean_img = clean_and_remove_background_from_bytes(image_bytes)
            vector = model.encode(clean_img).tolist()

            # Trả kèm ảnh đã tách nền (base64) để Render ghi đè ảnh sạch nền trắng lên server
            out_buf = io.BytesIO()
            if ext == '.png':
                clean_img.save(out_buf, format="PNG")
            else:
                clean_img.save(out_buf, format="JPEG", quality=92)
            cleaned_b64 = base64.b64encode(out_buf.getvalue()).decode('ascii')

            return jsonify({
                "status": "success",
                "vector": vector,
                "embedding_dimension": len(vector),
                "temp_image": os.path.basename(file.filename),
                "cleaned_image_base64": cleaned_b64,
            })

        # Chế độ 2: Nhận JSON image_path (tương thích ngược cho local XAMPP)
        data = request.get_json(silent=True)
        if not data or 'image_path' not in data:
            return jsonify({"status": "error", "message": "No image or image_path provided"}), 400

        image_path = data['image_path']
        if not os.path.exists(image_path):
            return jsonify({"status": "error", "message": "File not found"}), 404

        clean_img = clean_and_remove_background_from_path(image_path)
        vector = model.encode(clean_img).tolist()
        return jsonify({
            "status": "success",
            "vector": vector,
            "embedding_dimension": len(vector),
            "temp_image": os.path.basename(image_path),
        })
    except Exception as e:
        print(f"ERROR /scan: {e}")
        return jsonify({"status": "error", "message": "AI processing failed"}), 500


if __name__ == '__main__':
    app.run(host=AI_HOST, port=AI_PORT, debug=False)
