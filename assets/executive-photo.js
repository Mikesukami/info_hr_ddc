(() => {
    const input = document.querySelector("[data-prepare-executive-photo]");
    if (!input || typeof createImageBitmap !== "function" || typeof DataTransfer !== "function") return;

    const form = input.form;
    const status = form.querySelector("[data-executive-photo-status]");
    const prepared = form.elements.namedItem("photo_prepared");
    const toggle = form.querySelector("[data-photo-crop-toggle]");
    const editor = form.querySelector(".executive-photo-crop");
    const preview = editor.querySelector("canvas");
    const ctx = preview.getContext("2d");
    if (!ctx || typeof preview.toBlob !== "function" || typeof editor.showModal !== "function") return;

    const maxBytes = 100 * 1024;
    const aspect = 4 / 5;
    let image = null;
    let opening = false;
    let preparing = false;
    let drag = null;
    let draft = null;
    let selected = null;
    let view;

    function message(text = "") {
        status.textContent = text;
        status.hidden = !text;
    }

    function clearCrop() {
        if (editor.open) editor.close();
        image?.close();
        image = drag = draft = selected = null;
        toggle.textContent = "ครอปรูป";
        toggle.disabled = false;
    }

    const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

    function moveCrop(region, x, y) {
        return {
            ...region,
            x: clamp(x, 0, image.width - region.width),
            y: clamp(y, 0, image.height - region.height),
        };
    }

    function resizeCrop(anchor, point, sx, sy) {
        const availableX = sx > 0 ? image.width - anchor.x : anchor.x;
        const availableY = sy > 0 ? image.height - anchor.y : anchor.y;
        const maxWidth = Math.min(availableX, availableY * aspect);
        if (maxWidth < 1) return draft;
        const dx = (point.x - anchor.x) * sx;
        const dy = (point.y - anchor.y) * sy;
        const projected = (dx + dy / aspect) / (1 + 1 / (aspect * aspect));
        const width = clamp(projected, Math.min(maxWidth, 20 / view.scale), maxWidth);
        const height = width / aspect;
        return { x: anchor.x + (sx < 0 ? -width : 0), y: anchor.y + (sy < 0 ? -height : 0), width, height };
    }

    function drawCrop() {
        const scale = Math.min(preview.width / image.width, preview.height / image.height);
        const offsetX = (preview.width - image.width * scale) / 2;
        const offsetY = (preview.height - image.height * scale) / 2;
        view = { scale, offsetX, offsetY };
        const left = offsetX + draft.x * scale;
        const top = offsetY + draft.y * scale;
        const width = draft.width * scale;
        const height = draft.height * scale;
        ctx.clearRect(0, 0, preview.width, preview.height);
        ctx.drawImage(image, offsetX, offsetY, image.width * scale, image.height * scale);
        ctx.fillStyle = "rgba(0, 0, 0, 0.55)";
        ctx.fillRect(0, 0, preview.width, top);
        ctx.fillRect(0, top + height, preview.width, preview.height - top - height);
        ctx.fillRect(0, top, left, height);
        ctx.fillRect(left + width, top, preview.width - left - width, height);
        ctx.strokeStyle = "#fff";
        ctx.lineWidth = 2;
        ctx.strokeRect(left, top, width, height);
        const handleSize = Math.min(14, width / 3, height / 3);
        ctx.fillStyle = "#fff";
        for (const x of [left, left + width - handleSize]) {
            for (const y of [top, top + height - handleSize]) ctx.fillRect(x, y, handleSize, handleSize);
        }
    }

    function sourcePoint(event) {
        const bounds = preview.getBoundingClientRect();
        return {
            x: ((event.clientX - bounds.left) * preview.width / bounds.width - view.offsetX) / view.scale,
            y: ((event.clientY - bounds.top) * preview.height / bounds.height - view.offsetY) / view.scale,
        };
    }

    function cropHandle(point) {
        const bounds = preview.getBoundingClientRect();
        const target = 18 * preview.width / bounds.width / view.scale;
        const nearX = Math.min(target, draft.width / 3);
        const nearY = Math.min(target, draft.height / 3);
        const corners = [
            { x: draft.x, y: draft.y, sx: -1, sy: -1 },
            { x: draft.x + draft.width, y: draft.y, sx: 1, sy: -1 },
            { x: draft.x, y: draft.y + draft.height, sx: -1, sy: 1 },
            { x: draft.x + draft.width, y: draft.y + draft.height, sx: 1, sy: 1 },
        ];
        return corners.find(({ x, y }) => Math.abs(point.x - x) <= nearX && Math.abs(point.y - y) <= nearY);
    }

    function insideCrop(point) {
        return point.x >= draft.x && point.x <= draft.x + draft.width &&
            point.y >= draft.y && point.y <= draft.y + draft.height;
    }

    async function readImage(file) {
        if (!file.size || file.size > 5 * 1024 * 1024) {
            throw new Error("กรุณาเลือกรูปขนาดไม่เกิน 5 MB");
        }
        if (file.type && !["image/jpeg", "image/png", "image/webp"].includes(file.type)) {
            throw new Error("กรุณาเลือกไฟล์ JPG, PNG หรือ WebP");
        }
        const bitmap = await createImageBitmap(file);
        if (bitmap.width > 8000 || bitmap.height > 8000 || bitmap.width * bitmap.height > 16000000) {
            bitmap.close();
            throw new Error("รูปต้องไม่เกิน 8,000 พิกเซลต่อด้าน และ 16 ล้านพิกเซลรวม");
        }
        return bitmap;
    }

    async function encode(bitmap, { x, y, width, height }, file) {
        const canvas = document.createElement("canvas");
        const context = canvas.getContext("2d", { alpha: false });
        if (!context) throw new Error("เบราว์เซอร์ไม่สามารถเตรียมรูปได้");
        const fit = Math.min(1, 480 / width, 600 / height);
        // Keep the largest usable resolution and try high JPEG quality first.
        for (const scale of [fit, fit * 0.85, fit * 0.7]) {
            canvas.width = Math.max(1, Math.round(width * scale));
            canvas.height = Math.max(1, Math.round(height * scale));
            context.fillStyle = "#fff";
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.imageSmoothingQuality = "high";
            context.drawImage(bitmap, x, y, width, height, 0, 0, canvas.width, canvas.height);
            for (const quality of [0.94, 0.89, 0.84, 0.78, 0.72, 0.65]) {
                const blob = await new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", quality));
                if (input.files[0] !== file) return null;
                if (blob?.type === "image/jpeg" && blob.size > 0 && blob.size <= maxBytes) return blob;
            }
        }
        throw new Error("ย่อรูปให้ไม่เกิน 100 KB ไม่สำเร็จ กรุณาเลือกรูปใหม่");
    }

    function reportError(error) {
        message(error.name === "Error" ? error.message : "เปิดรูปไม่ได้ กรุณาเลือกไฟล์ JPG, PNG หรือ WebP ที่สมบูรณ์");
    }

    input.addEventListener("change", () => {
        clearCrop();
        prepared.value = "0";
        toggle.hidden = !input.files.length;
        message();
    });
    toggle.hidden = !input.files.length;

    toggle.addEventListener("click", async () => {
        if (preparing || opening) return;
        const file = input.files[0];
        if (!file) return;
        opening = toggle.disabled = true;
        message("กำลังเปิดรูป…");
        try {
            const bitmap = image || await readImage(file);
            if (input.files[0] !== file) {
                bitmap.close();
                return;
            }
            image = bitmap;
            const width = Math.min(image.width, image.height * aspect) * 0.8;
            const height = width / aspect;
            draft = selected || { x: (image.width - width) / 2, y: (image.height - height) / 2, width, height };
            editor.showModal();
            drawCrop();
            message();
            preview.focus();
        } catch (error) {
            if (input.files[0] === file) reportError(error);
        } finally {
            opening = toggle.disabled = false;
        }
    });

    editor.querySelector("[data-crop-confirm]").addEventListener("click", () => {
        selected = draft;
        toggle.textContent = "แก้ไขกรอบครอป";
        message("เลือกส่วนครอปแล้ว กดบันทึกรูปเพื่ออัปโหลด");
        editor.close();
    });
    editor.querySelector("[data-crop-full]").addEventListener("click", () => {
        selected = null;
        toggle.textContent = "ครอปรูป";
        message("เลือกใช้รูปเต็มแล้ว");
        editor.close();
    });
    editor.querySelector("[data-crop-cancel]").addEventListener("click", () => editor.close());
    editor.addEventListener("close", () => {
        drag = null;
        delete preview.dataset.cropCursor;
    });

    preview.addEventListener("pointerdown", event => {
        if (!editor.open || drag || event.button !== 0) return;
        const point = sourcePoint(event);
        const handle = cropHandle(point);
        if (handle) {
            const { sx, sy, x, y } = handle;
            drag = { anchor: { x: x - sx * draft.width, y: y - sy * draft.height }, sx, sy,
                offsetX: x - point.x, offsetY: y - point.y };
        } else if (insideCrop(point)) {
            drag = { move: true, offsetX: draft.x - point.x, offsetY: draft.y - point.y };
        } else {
            if (point.x < 0 || point.x > image.width || point.y < 0 || point.y > image.height) return;
            drag = { anchor: point, offsetX: 0, offsetY: 0 };
        }
        drag.id = event.pointerId;
        preview.setPointerCapture(event.pointerId);
    });
    preview.addEventListener("pointermove", event => {
        if (!editor.open) return;
        const point = sourcePoint(event);
        if (!drag) {
            const handle = cropHandle(point);
            preview.dataset.cropCursor = handle ? (handle.sx === handle.sy ? "nwse-resize" : "nesw-resize")
                : (insideCrop(point) ? "move" : "crosshair");
            return;
        }
        if (drag.id !== event.pointerId) return;
        point.x += drag.offsetX;
        point.y += drag.offsetY;
        draft = drag.move ? moveCrop(draft, point.x, point.y)
            : resizeCrop(drag.anchor, point, drag.sx ?? (point.x < drag.anchor.x ? -1 : 1),
                drag.sy ?? (point.y < drag.anchor.y ? -1 : 1));
        drawCrop();
    });
    preview.addEventListener("lostpointercapture", () => { drag = null; });
    preview.addEventListener("keydown", event => {
        const direction = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
        if (!editor.open || !Array.isArray(direction)) return;
        event.preventDefault();
        const step = (event.shiftKey ? 20 : 4) / view.scale;
        draft = moveCrop(draft, draft.x + direction[0] * step, draft.y + direction[1] * step);
        drawCrop();
    });

    form.addEventListener("submit", async event => {
        if (prepared.value === "1" || event.defaultPrevented || form.getAttribute("aria-busy") === "true") return;
        const file = input.files[0];
        if (!file) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (preparing || opening || editor.open) return;

        preparing = toggle.disabled = true;
        message("กำลังเตรียมรูป…");
        let fullImage;
        try {
            const bitmap = image || (fullImage = await readImage(file));
            if (input.files[0] !== file) return;
            const region = selected || { x: 0, y: 0, width: bitmap.width, height: bitmap.height };
            const blob = await encode(bitmap, region, file);
            if (!blob) return;
            const transfer = new DataTransfer();
            transfer.items.add(new File([blob], "executive.jpg", { type: "image/jpeg" }));
            input.files = transfer.files;
            prepared.value = "1";
            clearCrop();
            toggle.hidden = true;
            message();
            form.requestSubmit(event.submitter || undefined);
        } catch (error) {
            if (input.files[0] === file) reportError(error);
        } finally {
            fullImage?.close();
            preparing = toggle.disabled = false;
        }
    }, true);
})();
