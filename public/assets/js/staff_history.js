document.addEventListener('DOMContentLoaded', function () {
    window.viewTicketDetails = async function (ticketId, ticketCode) {
        // Cập nhật mã phiếu lên UI
        document.getElementById('modalTicketCode').innerText = ticketCode;
        const tbody = document.getElementById('ticketDetailBody');
        tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i><br>Đang tải dữ liệu...</td></tr>';

        // Mở modal
        const modal = new bootstrap.Modal(document.getElementById('staffTicketDetailModal'));
        modal.show();

        try {
            const response = await fetch(`index.php?page=tickets&action=get_ticket_details&ticket_id=${ticketId}`);
            const data = await response.json();

            tbody.innerHTML = '';

            if (data.status === 'error') {
                tbody.innerHTML = `<tr><td colspan="9" class="text-danger fw-bold">${data.message}</td></tr>`;
                return;
            }

            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-muted fst-italic">Phiếu này không có sản phẩm nào!</td></tr>';
                return;
            }

            let rows = '';
            data.forEach(item => {
                const imgSrc = item.product_image ? `assets/img_product/${item.product_image}` : 'assets/images/placeholder.png';
                let expected = parseInt(item.quantity) || 0;
                let actual = parseInt(item.processed_qty) || 0;
                let diffNum = actual - expected;

                let diffHtml = '';
                let locationList = [];

                if (Array.isArray(item.formatted_locations) && item.formatted_locations.length > 0) {
                    locationList = item.formatted_locations;
                } else if (item.note) {
                    const trimmedNote = String(item.note).trim();
                    if (trimmedNote.startsWith('[')) {
                        try {
                            const parsed = JSON.parse(trimmedNote);
                            if (Array.isArray(parsed) && parsed.length > 0) {
                                locationList = parsed.map(l => {
                                    const sName = l.shelf_name || `Kệ #${l.shelf_id || '?'}`;
                                    const slotPart = l.slot_code || (l.tier && l.slot ? `${l.tier}-${l.slot}` : '');
                                    const qtyPart = l.qty ? ` (${l.qty} đôi)` : '';
                                    return `${sName}_${slotPart}${qtyPart}`;
                                });
                            }
                        } catch (e) { }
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
                } else if (item.note && !String(item.note).trim().startsWith('[')) {
                    locationHtml = `<span class="small text-muted">${item.note}</span>`;
                }

                if (diffNum !== 0) {
                    let diffStr = diffNum > 0 ? `+${diffNum}` : `${diffNum}`;
                    let colorClass = diffNum > 0 ? 'text-info' : 'text-danger';
                    diffHtml = `<span class="fw-bold ${colorClass}">${diffStr}</span>`;
                } else {
                    diffHtml = `<span class="text-success fw-bold"><i class="fas fa-check"></i> Khớp</span>`;
                }

                rows += `
                    <tr>
                        <td class="p-2">
                            <img src="${imgSrc}" class="rounded shadow-sm border" style="width: 85px; height: 85px; object-fit: cover;">
                        </td>
                        <td class="fw-bold text-secondary text-uppercase" style="font-size: 0.8rem;">${item.brand}</td>
                        <td>
                            <div class="fw-bold text-primary" style="white-space: normal; line-height: 1.3;">
                                ${item.product_name}
                            </div>
                        </td>
                        <td>
                            <div class="variant-tag">${item.color}</div>
                            <div class="variant-tag mt-1">Size ${item.size}</div>
                        </td>
                        <td><span class="fw-bold fs-5">${expected}</span></td>
                        <td><span class="fw-bold fs-5 ${diffNum !== 0 ? 'text-danger' : 'text-success'}">${actual}</span></td>
                        <td>${diffHtml}</td>
                        <td>
                            <div style="white-space: normal; word-break: break-word; line-height: 1.4;">
                                ${locationHtml}
                            </div>
                        </td>
                        <td class="text-center pe-4">
                            <button type="button" class="btn btn-sm btn-outline-dark"
                                onclick="printImportTicketQR('${item.sku || ''}', '${item.product_name.replace(/'/g, "\\'").replace(/"/g, '\\"')}', '${item.color}', '${item.size}', '${item.variant_id}', '${item.import_date || ''}', '${item.staff_id || ''}', '${(item.staff_name || '').replace(/'/g, "\\'").replace(/"/g, '\\"')}', '${ticketId}', '${ticketCode}')"
                                title="In mã QR Nhập Kho">
                                <i class="fas fa-qrcode"></i>
                            </button>
                        </td>

                    </tr>
                `;
            });

            tbody.innerHTML = rows;

        } catch (error) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-danger fw-bold">Lỗi kết nối máy chủ! Không thể tải dữ liệu.</td></tr>';
            console.error(error);
        }
    };

    // Các hàm in mã QR cho Chi Tiết Phiếu Nhập
    window.printImportTicketQR = function (sku, name, color, size, vid, importDate, staffId, staffName, tid = '', ticketCode = '') {
        if (!vid || vid === 'undefined') {
            alert("Lỗi: Không tìm thấy ID biến thể!");
            return;
        }

        const isExport = String(ticketCode || '').toUpperCase().startsWith('PX-');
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
