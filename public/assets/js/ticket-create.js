document.addEventListener('DOMContentLoaded', function () {
    // 1. Thêm dòng động
    const btnAddRow = document.getElementById('addRow');
    if (btnAddRow) {
        btnAddRow.addEventListener('click', function () {
            let tbody = document.querySelector('#detailTable tbody');
            let newRow = tbody.rows[0].cloneNode(true);

            // Xóa dữ liệu cũ trên dòng mới copy
            newRow.querySelector('.brand-select').value = '';

            // Đặt lại ảnh về mặc định
            let imgPreview = newRow.querySelector('.img-preview');
            if (imgPreview) imgPreview.src = 'assets/images/placeholder.png';

            let prodSelect = newRow.querySelector('.product-select');
            prodSelect.innerHTML = '<option value="">Chọn Hãng trước</option>';
            prodSelect.disabled = true;

            let varSelect = newRow.querySelector('.variant-select');
            varSelect.innerHTML = '<option value="">Chọn Mẫu trước</option>';
            varSelect.disabled = true;

            let infoBox = newRow.querySelector('.smart-stock-info');
            if (infoBox) infoBox.innerHTML = '';

            newRow.querySelector('input[type="number"]').value = '';
            let unitCell = newRow.querySelector('.unit-price-cell');
            if (unitCell) unitCell.textContent = '0 đ';
            let lineCell = newRow.querySelector('.line-total-cell');
            if (lineCell) lineCell.textContent = '0 đ';

            // Nối dòng mới vào bảng
            tbody.appendChild(newRow);

            // Gắn lại sự kiện cho các dropdown của dòng mới
            attachEvents(newRow);
            recalculateTicketTotals();
        });
    }

    // 2. Alert Confirm & Cảnh báo thông minh trước khi submit form tạo phiếu
    const ticketForm = document.getElementById('ticketForm');
    if (ticketForm) {
        ticketForm.addEventListener('submit', function (e) {
            const ticketTypeInput = document.querySelector('input[name="ticket_type"]');
            const ticketType = ticketTypeInput ? ticketTypeInput.value : 'IMPORT';
            const rows = document.querySelectorAll('#detailTable tbody tr');
            const warningMessages = [];

            for (const row of rows) {
                const varSelect = row.querySelector('.variant-select');
                const qtyInput = row.querySelector('input[name="quantity[]"]');
                if (!varSelect || !qtyInput || !varSelect.value) continue;

                const opt = varSelect.options[varSelect.selectedIndex];
                if (!opt) continue;

                const qty = parseInt(qtyInput.value, 10) || 0;
                const currentStock = parseInt(opt.dataset.stock, 10) || 0;
                const hasEnoughData = opt.dataset.hasEnoughData === '1';
                const minStock = opt.dataset.minStock !== '' && opt.dataset.minStock !== undefined ? parseInt(opt.dataset.minStock, 10) : null;
                const suggestedImport = opt.dataset.suggestedImport !== '' && opt.dataset.suggestedImport !== undefined ? parseInt(opt.dataset.suggestedImport, 10) : null;
                const label = opt.dataset.label || opt.textContent.trim();

                if (ticketType === 'EXPORT') {
                    // Không cho phép xuất vượt quá số lượng tồn kho thực tế khả dụng
                    if (qty > currentStock) {
                        alert(`LỖI: Biến thể "${label}" chỉ còn ${currentStock} đôi khả dụng, không thể xuất ${qty} đôi!`);
                        e.preventDefault();
                        qtyInput.focus();
                        return;
                    }
                    const remainingStock = currentStock - qty;
                    if (hasEnoughData && minStock !== null && remainingStock <= minStock) {
                        warningMessages.push(
                            `[${label}] Cảnh báo: Sau khi xuất kho, tồn kho của biến thể này sẽ còn ${remainingStock} đôi, thấp hơn hoặc bằng ngưỡng cảnh báo ${minStock} đôi.`
                        );
                    }
                } else if (ticketType === 'IMPORT') {
                    if (hasEnoughData && suggestedImport !== null && qty > suggestedImport) {
                        warningMessages.push(
                            `[${label}] Cảnh báo: Số lượng nhập vượt mức đề xuất của hệ thống. Số lượng đề xuất: ${suggestedImport} đôi. Số lượng bạn đang nhập: ${qty} đôi. Bạn có chắc chắn muốn tiếp tục?`
                        );
                    }
                }
            }

            if (warningMessages.length > 0) {
                const confirmMsg = warningMessages.join('\n\n');
                if (!confirm(confirmMsg)) {
                    e.preventDefault();
                    return;
                }
            }

            if (!confirm('Bạn có chắc chắn muốn LƯU phiếu này không? Dữ liệu phiếu sẽ không thể chỉnh sửa sau khi Duyệt.')) {
                e.preventDefault();
            }
        });
    }

    // Hàm cập nhật thông tin cảnh báo & đề xuất thông minh cho từng dòng
    function updateRowSmartStockInfo(row) {
        const varSelect = row.querySelector('.variant-select');
        const qtyInput = row.querySelector('input[name="quantity[]"]');
        const infoBox = row.querySelector('.smart-stock-info');
        if (!varSelect || !infoBox) return;

        if (!varSelect.value) {
            infoBox.innerHTML = '';
            return;
        }

        const opt = varSelect.options[varSelect.selectedIndex];
        if (!opt) {
            infoBox.innerHTML = '';
            return;
        }

        const ticketType = (document.querySelector('input[name="ticket_type"]') || {}).value || 'IMPORT';
        const currentStock = parseInt(opt.dataset.stock, 10) || 0;
        const export30d = parseInt(opt.dataset.export30d, 10) || 0;
        const hasEnoughData = opt.dataset.hasEnoughData === '1';
        const minStock = opt.dataset.minStock !== '' && opt.dataset.minStock !== undefined ? parseInt(opt.dataset.minStock, 10) : null;
        const suggestedImport = opt.dataset.suggestedImport !== '' && opt.dataset.suggestedImport !== undefined ? parseInt(opt.dataset.suggestedImport, 10) : null;
        const qty = qtyInput && qtyInput.value !== '' ? (parseInt(qtyInput.value, 10) || 0) : null;

        if (ticketType === 'IMPORT') {
            if (!hasEnoughData) {
                infoBox.innerHTML = `
                    <div class="p-2 rounded bg-light border mt-1">
                        <div>Tồn kho hiện tại: <strong>${currentStock} đôi</strong> | Xuất 30 ngày: <strong>0 đôi</strong></div>
                        <div>Trạng thái: <span class="badge bg-secondary">Chưa đủ dữ liệu</span> <span class="text-muted">(không tự động đề xuất)</span></div>
                    </div>`;
                return;
            }

            let warnHtml = '';
            if (qty !== null && suggestedImport !== null && qty > suggestedImport) {
                warnHtml = `<div class="text-danger fw-bold mt-1"><i class="fas fa-exclamation-triangle me-1"></i>Vượt mức đề xuất (${qty} &gt; ${suggestedImport} đôi).</div>`;
            }

            infoBox.innerHTML = `
                <div class="p-2 rounded bg-light border mt-1">
                    <div>Tồn kho hiện tại: <strong>${currentStock} đôi</strong> | Xuất 30 ngày: <strong>${export30d} đôi</strong></div>
                    <div>Đề xuất nhập: <strong class="text-primary">${suggestedImport} đôi</strong> (Ngưỡng thấp: ${minStock})</div>
                    ${warnHtml}
                </div>`;
        } else {
            // EXPORT
            const remaining = qty !== null ? (currentStock - qty) : currentStock;
            let warnHtml = '';
            if (qty !== null && qty > currentStock) {
                warnHtml = `<div class="text-danger fw-bold mt-1"><i class="fas fa-times-circle me-1"></i>Vượt quá tồn kho khả dụng (${currentStock} đôi)!</div>`;
            } else if (qty !== null && hasEnoughData && minStock !== null && remaining <= minStock) {
                warnHtml = `<div class="text-warning text-dark fw-bold mt-1"><i class="fas fa-exclamation-triangle me-1"></i>Sau khi xuất còn <strong>${remaining} đôi</strong> (&le; ngưỡng cảnh báo ${minStock} đôi).</div>`;
            }

            const minText = hasEnoughData ? `<strong>${minStock} đôi</strong>` : `<span class="badge bg-secondary">Chưa đủ dữ liệu</span>`;
            const remText = qty !== null ? ` | Dự kiến sau xuất: <strong class="${remaining <= (minStock ?? -1) ? 'text-danger' : 'text-success'}">${remaining} đôi</strong>` : '';

            infoBox.innerHTML = `
                <div class="p-2 rounded bg-light border mt-1">
                    <div>Tồn hiện tại: <strong>${currentStock} đôi</strong> | Xuất 30 ngày: <strong>${export30d} đôi</strong></div>
                    <div>Ngưỡng cảnh báo thấp: ${minText}${remText}</div>
                    ${warnHtml}
                </div>`;
        }
    }

    // Tính Đơn giá, Thành tiền từng dòng và Tổng tiền cuối bảng
    function recalculateTicketTotals() {
        let grandTotal = 0;
        document.querySelectorAll('#detailTable tbody tr').forEach(row => {
            const varSelect = row.querySelector('.variant-select');
            const qtyInput = row.querySelector('input[name="quantity[]"]');
            const unitCell = row.querySelector('.unit-price-cell');
            const lineCell = row.querySelector('.line-total-cell');

            let unitPrice = 0;
            if (varSelect && varSelect.value && varSelect.selectedIndex >= 0) {
                const opt = varSelect.options[varSelect.selectedIndex];
                unitPrice = parseFloat(opt?.dataset?.importPrice || '0') || 0;
            }
            const qty = qtyInput ? (parseInt(qtyInput.value, 10) || 0) : 0;
            const lineTotal = unitPrice * qty;
            grandTotal += lineTotal;

            if (unitCell) unitCell.textContent = unitPrice.toLocaleString('vi-VN') + ' đ';
            if (lineCell) lineCell.textContent = lineTotal.toLocaleString('vi-VN') + ' đ';
        });
        const grandEl = document.getElementById('detailGrandTotal');
        if (grandEl) grandEl.textContent = grandTotal.toLocaleString('vi-VN') + ' đ';
    }

    // 3. Xử lý AJAX liên hoàn Dropdowns (Hãng -> Mẫu -> Biến thể)
    function attachEvents(row) {
        // Sự kiện Xóa dòng
        row.querySelector('.btn-remove').addEventListener('click', function () {
            if (document.querySelectorAll('#detailTable tbody tr').length > 1) {
                row.remove();
                recalculateTicketTotals();
            } else {
                alert('Phải có ít nhất 1 dòng sản phẩm trong phiếu!');
            }
        });

        let brandSelect = row.querySelector('.brand-select');
        let prodSelect = row.querySelector('.product-select');
        let varSelect = row.querySelector('.variant-select');
        let qtyInput = row.querySelector('input[name="quantity[]"]');
        let infoBox = row.querySelector('.smart-stock-info');
        let imgPreview = row.querySelector('.img-preview'); // Bắt thẻ ảnh

        // Khi chọn Biến thể hoặc thay đổi số lượng -> cập nhật thông tin cảnh báo/đề xuất + tổng tiền
        varSelect.addEventListener('change', function () {
            updateRowSmartStockInfo(row);
            recalculateTicketTotals();
        });
        if (qtyInput) {
            qtyInput.addEventListener('input', function () {
                updateRowSmartStockInfo(row);
                recalculateTicketTotals();
            });
        }

        // Khi chọn Hãng (Brand) -> Load danh sách Mẫu giày
        brandSelect.addEventListener('change', function () {
            let brandId = this.value;
            prodSelect.innerHTML = '<option value="">Đang tải...</option>';
            varSelect.innerHTML = '<option value="">Chọn Mẫu trước</option>';
            varSelect.disabled = true;
            if (infoBox) infoBox.innerHTML = '';

            // Nếu đổi hãng thì reset ảnh
            if (imgPreview) imgPreview.src = 'assets/images/placeholder.png';

            if (brandId) {
                fetch(`index.php?page=tickets&action=get_products&brand_id=${brandId}`)
                    .then(res => res.json())
                    .then(data => {
                        prodSelect.disabled = false;
                        prodSelect.innerHTML = '<option value="">Chọn Mẫu Giày</option>';
                        data.forEach(p => {
                            prodSelect.innerHTML += `<option value="${p.product_id}">${p.product_name}</option>`;
                        });
                    });
            } else {
                prodSelect.disabled = true;
            }
        });

        // Khi chọn Mẫu giày -> Load danh sách Biến thể VÀ LẤY ẢNH
        prodSelect.addEventListener('change', function () {
            let prodId = this.value;
            varSelect.innerHTML = '<option value="">Đang tải...</option>';
            if (infoBox) infoBox.innerHTML = '';

            // Lấy loại phiếu từ input hidden trong form
            let ticketType = document.querySelector('input[name="ticket_type"]').value;

            if (prodId) {
                fetch(`index.php?page=tickets&action=get_variants&product_id=${prodId}&type=${ticketType}`)
                    .then(res => res.json())
                    .then(data => {
                        varSelect.disabled = false;
                        varSelect.innerHTML = '<option value="">Chọn Màu & Size</option>';

                        // LẤY ẢNH GẮN VÀO GIAO DIỆN Ở ĐÂY NÈ
                        if (data && data.length > 0 && data[0].product_image) {
                            imgPreview.src = `assets/img_product/${data[0].product_image}`;
                        } else {
                            imgPreview.src = 'assets/images/placeholder.png';
                        }

                        // Hiển thị danh sách
                        if (data.length === 0) {
                            varSelect.innerHTML = '<option value="">(Tạm hết hàng)</option>';
                            varSelect.disabled = true;
                        } else {
                            data.forEach(v => {
                                let stockInfo = `(Tồn: ${v.stock})`;
                                const opt = document.createElement('option');
                                opt.value = v.variant_id;
                                opt.textContent = `${v.color} - Size ${v.size} ${stockInfo}`;
                                opt.dataset.stock = v.stock ?? 0;
                                opt.dataset.export30d = v.total_export_30d ?? 0;
                                opt.dataset.minStock = v.min_stock !== null && v.min_stock !== undefined ? v.min_stock : '';
                                opt.dataset.targetStock = v.target_stock !== null && v.target_stock !== undefined ? v.target_stock : '';
                                opt.dataset.suggestedImport = v.suggested_import !== null && v.suggested_import !== undefined ? v.suggested_import : '';
                                opt.dataset.hasEnoughData = v.has_enough_data ? '1' : '0';
                                opt.dataset.importPrice = v.import_price ?? 0;
                                opt.dataset.label = `${v.color} - Size ${v.size}`;
                                varSelect.appendChild(opt);
                            });
                        }
                    });
            } else {
                varSelect.disabled = true;
                if (imgPreview) imgPreview.src = 'assets/images/placeholder.png';
            }
        });
    }

    // Kích hoạt sự kiện cho dòng đầu tiên khi trang vừa load xong
    let firstRow = document.querySelector('#detailTable tbody tr');
    if (firstRow) {
        attachEvents(firstRow);
    }

    // =========================================================
    // 4. XỬ LÝ MODAL ĐỔI NHÂN VIÊN TRONG BẢNG LỊCH SỬ PHIẾU
    // =========================================================
    const staffButtons = document.querySelectorAll('.btn-change-staff');
    if (staffButtons.length > 0) {
        staffButtons.forEach(btn => {
            btn.addEventListener('click', function () {
                const ticketId = this.getAttribute('data-ticket-id');
                const ticketCode = this.getAttribute('data-ticket-code');
                const staffId = this.getAttribute('data-staff-id') || '';
                const staffName = this.getAttribute('data-staff-name');
                const ticketNote = this.getAttribute('data-ticket-note') || '';

                document.getElementById('modal_ticket_id').value = ticketId;
                document.getElementById('modal_ticket_code').value = ticketCode;
                document.getElementById('modal_current_staff').value = staffName;
                const newStaffSel = document.getElementById('modal_new_staff_id');
                if (newStaffSel && staffId) newStaffSel.value = staffId;
                const noteEl = document.getElementById('modal_ticket_note');
                if (noteEl) noteEl.value = ticketNote;
            });
        });
    }

    // =========================================================
    // 5. XỬ LÝ MODAL XEM CHI TIẾT PHIẾU BẰNG AJAX
    // =========================================================
    const viewButtons = document.querySelectorAll('.btn-view-details');
    if (viewButtons.length > 0) {
        viewButtons.forEach(btn => {
            btn.addEventListener('click', function () {
                const ticketId = this.getAttribute('data-ticket-id');
                const ticketCode = this.getAttribute('data-ticket-code');
                const ticketStatus = this.getAttribute('data-ticket-status') || '';
                const ticketOrder = this.getAttribute('data-ticket-order') || '-';
                const ticketCreated = this.getAttribute('data-ticket-created') || '-';
                const ticketCompleted = this.getAttribute('data-ticket-completed') || '-';
                const ticketCreator = this.getAttribute('data-ticket-creator') || '-';
                const ticketStaff = this.getAttribute('data-ticket-staff') || '-';
                const ticketNote = this.getAttribute('data-ticket-note') || '-';

                document.getElementById('view_ticket_code').textContent = ticketCode;

                const headerBox = document.getElementById('ticketDetailHeaderInfo');
                const escH = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                const renderHeader = (info) => {
                    if (!headerBox) return;
                    const st = info.status || '-';
                    let stCls = 'bg-secondary';
                    if (st === 'Chờ xử lý' || st === 'Chờ duyệt') stCls = 'bg-warning text-dark';
                    else if (st === 'Đang xử lý' || st === 'Chờ nhập hàng') stCls = 'bg-info text-dark';
                    else if (st === 'Tạm ngừng' || st === 'Có sai lệch') stCls = 'bg-danger';
                    else if (st === 'Chờ lập biên bản') stCls = 'bg-primary';
                    else if (st === 'Đã hoàn thành') stCls = 'bg-success';
                    const isExpTk = String(info.code || '').toUpperCase().startsWith('PX-');
                    headerBox.innerHTML = `
                        <div class="row g-3">
                            <div class="col-md-4 d-flex flex-column gap-1">
                                <div><strong>Mã phiếu:</strong> <span class="text-warning fw-bold">${escH(info.code)}</span></div>
                                ${isExpTk ? '' : `<div><strong>Mã đơn hàng:</strong> ${escH(info.order || '-')}</div>`}
                                <div><strong>${isExpTk ? 'Ngày tạo phiếu xuất:' : 'Ngày tạo phiếu nhập:'}</strong> ${escH(info.created || '-')}</div>
                            </div>
                            <div class="col-md-4 d-flex flex-column gap-1">
                                <div><strong>${isExpTk ? 'Người tạo phiếu xuất:' : 'Người tạo phiếu nhập:'}</strong> ${escH(info.creator || '-')}</div>
                                <div><strong>${isExpTk ? 'Nhân viên xuất:' : 'Nhân viên nhập:'}</strong> ${escH(info.staff || '-')}</div>
                                <div><strong>${isExpTk ? 'Ngày xuất:' : 'Ngày nhập:'}</strong> ${escH(info.completed || '-')}</div>
                            </div>
                            <div class="col-md-4 d-flex flex-column gap-1">
                                <div><strong>Trạng thái:</strong> <span class="badge ${stCls}">${escH(st)}</span></div>
                                <div><strong>Ghi chú:</strong> ${escH(info.note || '-')}</div>
                            </div>
                        </div>
                    `;
                };
                renderHeader({
                    code: ticketCode,
                    order: ticketOrder,
                    created: ticketCreated,
                    creator: ticketCreator,
                    staff: ticketStaff,
                    completed: ticketCompleted,
                    status: ticketStatus,
                    note: ticketNote
                });
                // Bổ sung thông tin mã đơn hàng & người tạo phiếu từ workflow_bundle_ajax nếu có
                fetch(`index.php?page=workflow_bundle_ajax&ticket_id=${ticketId}`)
                    .then(r => r.json())
                    .then(j => {
                        if (j && j.status === 'success' && j.data && j.data.ticket) {
                            const tk = j.data.ticket;
                            const po = j.data.purchase_order || {};
                            const fmtDt = raw => {
                                if (!raw) return '-';
                                const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
                                return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(raw).slice(0, 16);
                            };
                            renderHeader({
                                code: tk.ticket_code || ticketCode,
                                order: po.order_code || tk.order_code || ticketOrder,
                                created: tk.created_at ? fmtDt(tk.created_at) : ticketCreated,
                                creator: tk.accountant_name || tk.manager_name || ticketCreator,
                                staff: tk.staff_name || ticketStaff,
                                completed: tk.completed_at ? fmtDt(tk.completed_at) : ticketCompleted,
                                status: tk.status || ticketStatus,
                                note: tk.note || ticketNote
                            });
                        }
                    })
                    .catch(() => {});

                const unlockForm = document.getElementById('unlockImportForm');
                const unlockInput = document.getElementById('unlock_ticket_id');
                if (unlockForm && unlockInput) {
                    if (ticketStatus === 'Chờ lập biên bản') {
                        unlockInput.value = ticketId;
                        unlockForm.classList.remove('d-none');
                    } else {
                        unlockInput.value = '';
                        unlockForm.classList.add('d-none');
                    }
                }
                const pdfExportBtn = document.getElementById('btn_export_import_ticket_pdf');
                if (pdfExportBtn) {
                    pdfExportBtn.href = `index.php?page=workflow_export_import_ticket_pdf&ticket_id=${ticketId}`;
                    pdfExportBtn.classList.remove('d-none');
                }
                const isCompleted = (ticketStatus === 'Đã hoàn thành');
                const isWarehouseTicket = !/^DN/i.test(String(ticketCode || '').trim());
                const showQrCol = isCompleted && isWarehouseTicket;
                const qrTh = document.getElementById('th_detail_qr_col');
                if (qrTh) qrTh.classList.toggle('d-none', !showQrCol);

                const tbody = document.getElementById('detailModalBody');
                tbody.innerHTML = `<tr><td colspan="${showQrCol ? 12 : 11}" class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i><br>Đang tải dữ liệu...</td></tr>`;

                fetch(`index.php?page=tickets&action=get_ticket_details&ticket_id=${ticketId}`)
                    .then(res => res.json())
                    .then(data => {
                        tbody.innerHTML = '';

                        if (data.status === 'error') {
                            tbody.innerHTML = `<tr><td colspan="10" class="text-danger fw-bold">${data.message}</td></tr>`;
                            return;
                        }

                        if (data.length === 0) {
                            tbody.innerHTML = '<tr><td colspan="10" class="text-muted fst-italic">Phiếu này không có sản phẩm nào!</td></tr>';
                            return;
                        }

                        const isNotImportedYet = ['Chờ nhập hàng', 'Chờ xử lý', 'Đang xử lý', 'Tạm ngừng'].includes(ticketStatus);
                        let sumExpected = 0;
                        let sumActual = 0;
                        let grandTotal = 0;

                        data.forEach(item => {
                            const imgSrc = item.product_image ? `assets/img_product/${item.product_image}` : 'assets/images/placeholder.png';
                            let expected = parseInt(item.quantity) || 0;
                            let actual = parseInt(item.processed_qty) || 0;
                            let unitPrice = Number(item.import_price || 0);
                            let lineQty = isNotImportedYet ? expected : actual;
                            let lineTotal = lineQty * unitPrice;
                            sumExpected += expected;
                            sumActual += actual;
                            grandTotal += lineTotal;
                            let diffNum = actual - expected;

                            let diffHtml = '';
                            let locationList = [];
                            let cleanNote = '';

                            if (!isNotImportedYet && Array.isArray(item.formatted_locations) && item.formatted_locations.length > 0) {
                                locationList = item.formatted_locations;
                            }

                            if (item.note) {
                                const trimmedNote = String(item.note).trim();
                                if (trimmedNote.startsWith('[') || trimmedNote.startsWith('{')) {
                                    try {
                                        const parsed = JSON.parse(trimmedNote);
                                        if (Array.isArray(parsed)) {
                                            if (locationList.length === 0 && parsed.length > 0) {
                                                locationList = parsed.map(l => {
                                                    const sName = l.shelf_name || `Kệ #${l.shelf_id || '?'}`;
                                                    const slotPart = l.slot_code || (l.tier && l.slot ? `${l.tier}-${l.slot}` : '');
                                                    const qtyPart = l.qty ? ` (${l.qty} đôi)` : '';
                                                    return `${sName}_${slotPart}${qtyPart}`;
                                                });
                                            }
                                        } else if (parsed && typeof parsed === 'object') {
                                            if (parsed.note) {
                                                cleanNote = String(parsed.note).trim();
                                            }
                                            if (locationList.length === 0 && Array.isArray(parsed.locations) && parsed.locations.length > 0) {
                                                locationList = parsed.locations.map(l => {
                                                    const sName = l.shelf_name || `Kệ #${l.shelf_id || '?'}`;
                                                    const slotPart = l.slot_code || (l.tier && l.slot ? `${l.tier}-${l.slot}` : '');
                                                    const qtyPart = l.qty ? ` (${l.qty} đôi)` : '';
                                                    return `${sName}_${slotPart}${qtyPart}`;
                                                });
                                            }
                                        }
                                    } catch (e) {
                                        cleanNote = trimmedNote;
                                    }
                                } else {
                                    cleanNote = trimmedNote;
                                }
                            }

                            let locationHtml = `<span class="text-black-50">-</span>`;
                            if (locationList.length > 0) {
                                const visibleLocs = locationList.slice(0, 3);
                                locationHtml = visibleLocs
                                    .map(loc => `<div class="small fw-semibold mb-1"><i class="fas fa-map-marker-alt text-danger me-1"></i>${loc}</div>`)
                                    .join('');

                                if (locationList.length > 3) {
                                    const titleText = `${item.product_name} (${item.color} - Size ${item.size})`;
                                    const allLocsEncoded = encodeURIComponent(JSON.stringify({ title: titleText, locations: locationList }));
                                    locationHtml += `<button type="button" class="btn btn-link btn-sm p-0 text-primary fw-bold text-decoration-none" onclick="showAllVariantLocations('${allLocsEncoded}')">Xem thêm (+${locationList.length - 3})</button>`;
                                }
                            }

                            let noteHtml = cleanNote ? `<span class="small text-muted">${cleanNote}</span>` : `<span class="text-black-50">-</span>`;

                            let actualHtml = '';
                            if (isNotImportedYet) {
                                actualHtml = `<span class="text-white-50">-</span>`;
                                diffHtml = `<span class="text-white-50">-</span>`;
                                locationHtml = `<span class="text-white-50">-</span>`;
                            } else {
                                actualHtml = `<span class="fw-bold fs-5 ${diffNum !== 0 ? 'text-danger' : 'text-success'}">${actual}</span>`;
                                if (diffNum !== 0) {
                                    let diffStr = diffNum > 0 ? `+${diffNum}` : `${diffNum}`;
                                    let colorClass = diffNum > 0 ? 'text-info' : 'text-danger';
                                    diffHtml = `<span class="fw-bold ${colorClass}">${diffStr}</span>`;
                                } else {
                                    diffHtml = `<span class="text-success fw-bold"><i class="fas fa-check"></i> Khớp</span>`;
                                }
                            }

                            tbody.innerHTML += `
                                <tr>
                                    <td class="p-2">
                                        <img src="${imgSrc}" class="rounded shadow-sm border" style="width: 85px; height: 85px; object-fit: cover;">
                                    </td>
                                    <td class="fw-bold text-secondary text-uppercase" style="font-size: 0.8rem;">${item.brand}</td>
                                    <td >
                                        <div class="fw-bold text-primary" style="white-space: normal; line-height: 1.3;">
                                            ${item.product_name}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="variant-tag">${item.color}</div>
                                        <div class="variant-tag mt-1">Size ${item.size}</div>
                                    </td>
                                    <td><span class="fw-bold fs-5">${expected}</span></td>
                                    <td>${actualHtml}</td>
                                    <td>${diffHtml}</td>
                                    <td class="text-end small">${unitPrice.toLocaleString('vi-VN')} đ</td>
                                    <td class="text-end fw-bold text-warning">${lineTotal.toLocaleString('vi-VN')} đ</td>
                                    <td>
                                        <div style="white-space: normal; word-break: break-word; line-height: 1.4;">
                                            ${locationHtml}
                                        </div>
                                    </td>
                                    <td>
                                        <div style="white-space: normal; word-break: break-word; line-height: 1.4;">
                                            ${noteHtml}
                                        </div>
                                    </td>
                                    ${showQrCol ? `
                                    <td class="text-center pe-4">
                                        <button type="button" class="btn btn-sm btn-outline-dark"
                                            onclick="printImportTicketQR('${item.sku || ''}', '${item.product_name.replace(/'/g, "\\'").replace(/"/g, '\\"')}', '${item.color}', '${item.size}', '${item.variant_id}', '${item.import_date || ''}', '${item.staff_id || ''}', '${(item.staff_name || '').replace(/'/g, "\\'").replace(/"/g, '\\"')}', '${ticketId}', '${ticketCode}')"
                                            title="In mã QR Nhập Kho">
                                            <i class="fas fa-qrcode"></i>
                                        </button>
                                    </td>
                                    ` : ''}

                                </tr>
                            `;

                        });
                        tbody.innerHTML += `
                            <tr style="background: rgba(0,0,0,0.35);">
                                <td colspan="4" class="text-end fw-bold">TỔNG CỘNG:</td>
                                <td class="fw-bold">${sumExpected}</td>
                                <td class="fw-bold">${isNotImportedYet ? '-' : sumActual}</td>
                                <td></td>
                                <td></td>
                                <td class="text-end fw-bold text-warning">${grandTotal.toLocaleString('vi-VN')} đ</td>
                                <td colspan="${showQrCol ? 3 : 2}"></td>
                            </tr>
                        `;
                    })
                    .catch(err => {
                        tbody.innerHTML = '<tr><td colspan="10" class="text-danger fw-bold">Lỗi kết nối máy chủ! Không thể tải dữ liệu.</td></tr>';
                        console.error(err);
                    });
            });
        });
    }

    // =========================================================
    // 6. XỬ LÝ REAL-TIME PUSHER: TỰ ĐỘNG CẬP NHẬT BẢNG LỊCH SỬ
    // =========================================================
    if (typeof Pusher !== 'undefined') {
        const pusherManager = new Pusher(PUSHER_CONFIG.key, { cluster: PUSHER_CONFIG.cluster, forceTLS: true });

        const channelManager = pusherManager.subscribe('warehouse-channel');

        channelManager.bind('ticket-status-changed', function (data) {
            console.log("Đã nhận tín hiệu Pusher:", data); // Bật để soi lỗi

            // Tìm đúng dòng của phiếu vừa bị thay đổi
            const row = document.getElementById('row-ticket-' + data.ticket_id);
            if (row) {
                // 1. Cập nhật nhãn trạng thái (Đổi màu Badge)
                const statusCell = row.querySelector('.ticket-status-cell');
                if (statusCell) {
                    let bgClass = 'bg-secondary';
                    if (data.status === 'Chờ xử lý') bgClass = 'bg-warning text-dark';
                    if (data.status === 'Đang xử lý') bgClass = 'bg-info text-dark';
                    if (data.status === 'Tạm ngừng') bgClass = 'bg-danger';
                    if (data.status === 'Đã hoàn thành') bgClass = 'bg-success';
                    if (data.status === 'Có sai lệch') bgClass = 'bg-danger';
                    statusCell.innerHTML = `<span class="badge ${bgClass}">${data.status}</span>`;
                }

                // 2. Cập nhật thời gian hoàn thành (NẾU CÓ)
                if (['Đã hoàn thành', 'Có sai lệch'].includes(data.status) && data.completed_at) {
                    const timeCell = row.querySelector('.ticket-time-cell');
                    if (timeCell) {
                        let colorClass = data.status === 'Có sai lệch' ? 'text-danger' : 'text-success';
                        timeCell.innerHTML = `<span class="${colorClass} fw-bold">${data.completed_at}</span>`;
                    }
                }

                // 3. Ẩn/Hiện nút Sửa NV và Xóa tùy theo trạng thái
                const btnChange = row.querySelector('.btn-change-staff');
                const formDelete = row.querySelector('.form-delete-ticket');

                // Xác định ô chứa các nút thao tác (ô cuối cùng của hàng)
                const actionCell = row.cells[row.cells.length - 1];

                if (data.status !== 'Chờ xử lý' && data.status !== 'Tạm ngừng') {
                    // Ẩn cả nút chỉ định nhân viên và nút xóa
                    if (btnChange) btnChange.classList.add('d-none');
                    if (formDelete) formDelete.classList.add('d-none');

                    // Hiển thị nhãn "Khóa sửa" nếu chưa có sẵn trên giao diện
                    if (actionCell && !actionCell.querySelector('.lock-span')) {
                        const lockSpan = document.createElement('span');
                        lockSpan.className = 'text-muted small ms-1 lock-span';
                        lockSpan.innerHTML = '<i class="fas fa-lock"></i> Khóa sửa';
                        actionCell.appendChild(lockSpan);
                    }
                } else {
                    // Đang ở trạng thái PENDING hoặc PAUSED -> Cho phép sửa nhân viên
                    if (btnChange) btnChange.classList.remove('d-none');

                    // Chỉ hiện nút xóa khi trạng thái thực sự là PENDING
                    if (data.status === 'Chờ xử lý') {
                        if (formDelete) formDelete.classList.remove('d-none');
                    } else {
                        if (formDelete) formDelete.classList.add('d-none');
                    }

                    // Dọn dẹp nhãn "Khóa sửa" nếu có
                    const lockSpan = row.querySelector('.lock-span');
                    if (lockSpan) {
                        lockSpan.remove();
                    }
                }

            }
        });
    }

    // Các hàm in mã QR cho Chi Tiết Phiếu Nhập
    window.printImportTicketQR = function (sku, name, color, size, vid, importDate, staffId, staffName, tid = '', ticketCode = '') {
        if (!vid || vid === 'undefined') {
            alert("Lỗi: Không tìm thấy ID biến thể!");
            return;
        }

        const pageTicketType = (document.querySelector('input[name="ticket_type"]') || {}).value || '';
        const isExport = String(ticketCode || '').toUpperCase().startsWith('PX-') || pageTicketType === 'EXPORT';
        const defaultBase = window.location.origin + window.location.pathname.replace(/\/public\/.*$/, '/');
        const baseUrl = window.QR_BASE_URL || defaultBase;
        const targetUrl = `${baseUrl}check_QR.php?tid=${encodeURIComponent(tid || '')}&vid=${vid}&import_date=${encodeURIComponent(importDate)}&staff_id=${staffId}&staff_name=${encodeURIComponent(staffName)}`;
        const qrImageUrl = `https://quickchart.io/qr?text=${encodeURIComponent(targetUrl)}&size=250`;

        const formatDate = (dateStr) => {
            if (!dateStr) return 'Chờ xử lý';
            try {
                const d = new Date(dateStr);
                if (isNaN(d.getTime())) return dateStr;
                return d.toLocaleDateString('vi-VN') + ' ' + d.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
            } catch (e) { return dateStr; }
        };

        const html = `
        <div class="text-center">
            <p class="mb-1"><strong>${name}</strong></p>
            <p class="small text-muted mb-2">${color} - Size ${size}</p>
            <img src="${qrImageUrl}" style="width: 250px; height: 250px;" class="border p-2 shadow-sm rounded">
            <p class="mt-3 mb-0 small ${isExport ? 'text-danger fw-bold' : 'text-secondary'}">${isExport ? 'MÃ TRUY XUẤT XUẤT KHO' : 'MÃ TRUY XUẤT NHẬP KHO'}</p>
            <p class="fw-bold text-dark mb-1">SKU: ${sku}</p>
            <hr class="my-2">
            <div class="text-start small p-2 rounded text-dark" style="font-size: 0.8rem; line-height: 1.4;">
                <div><strong>${isExport ? 'Ngày xuất:' : 'Ngày nhập:'}</strong> ${formatDate(importDate)}</div>
                <div><strong>${isExport ? 'NV xuất:' : 'NV nhập:'}</strong> [#${staffId || ''}] ${staffName || 'Chưa rõ'}</div>
            </div>
        </div>
    `;

        // Xóa alert QR cũ nếu đang mở
        const oldAlert = document.getElementById('qrInlineAlertBox');
        if (oldAlert) oldAlert.remove();

        const alertBox = document.createElement('div');
        alertBox.id = 'qrInlineAlertBox';
        alertBox.setAttribute('role', 'alert');
        alertBox.className = 'alert alert-light border border-dark shadow-lg p-3';
        alertBox.style.cssText = 'position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 9999; width: 320px; max-width: 92vw; background: #fff;';
        alertBox.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fw-bold small text-dark"><i class="fas fa-qrcode me-1"></i>MÃ QR SẢN PHẨM</span>
                <button type="button" class="btn-close btn-sm" onclick="document.getElementById('qrInlineAlertBox').remove()" aria-label="Close"></button>
            </div>
            <div id="qrContentArea">${html}</div>
            <div class="d-flex gap-2 mt-2">
                <button type="button" class="btn btn-dark btn-sm w-100 fw-bold" onclick="startPrint()">IN MÃ QR</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.getElementById('qrInlineAlertBox').remove()">Đóng</button>
            </div>
        `;
        document.body.appendChild(alertBox);
    };

    window.showAllVariantLocations = function (encodedData) {
        try {
            const payload = JSON.parse(decodeURIComponent(encodedData));
            const locs = payload.locations || [];
            const titleEl = document.getElementById('allLocationsModalTitle');
            const bodyEl = document.getElementById('allLocationsModalBody');
            const countEl = document.getElementById('allLocationsModalCount');
            const modalEl = document.getElementById('allLocationsModal');

            if (titleEl) titleEl.innerText = payload.title || 'Tất cả vị trí lưu kho';
            if (countEl) countEl.innerText = `Tổng cộng: ${locs.length} vị trí`;
            if (bodyEl) {
                bodyEl.innerHTML = locs.map((loc, idx) => `
                    <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
                        <span class="fw-semibold text-dark">
                            <i class="fas fa-map-marker-alt text-danger me-2"></i>${loc}
                        </span>
                        <span class="text-muted small">#${idx + 1}</span>
                    </div>
                `).join('');
            }
            if (modalEl) {
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            }
        } catch (e) {
            alert('Không thể hiển thị danh sách vị trí.');
        }
    };

    window.startPrint = function () {
        window.print();
    };

});