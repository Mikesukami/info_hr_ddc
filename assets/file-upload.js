"use strict";
(() => {
    function fileSize(bytes) {
        if (bytes < 1024) return bytes + " B";
        return bytes < 1024 * 1024
            ? (bytes / 1024).toFixed(1) + " KB"
            : (bytes / (1024 * 1024)).toFixed(2) + " MB";
    }

    for (const input of document.querySelectorAll('input[type="file"][data-file-upload]')) {
        const label = input.closest(".file-upload");
        const surface = label?.querySelector("[data-file-upload-surface]");
        if (!surface) continue;
        const title = surface.querySelector("[data-file-upload-title]");
        const meta = surface.querySelector("[data-file-upload-meta]");
        const button = surface.querySelector(".file-upload-button");
        const hint = meta.textContent;
        const initialTitle = title.textContent;

        function render() {
            const file = input.files[0];
            label.classList.toggle("has-file", Boolean(file));
            title.textContent = file ? file.name : initialTitle;
            meta.textContent = file ? fileSize(file.size) + " · " + hint : hint;
            button.textContent = file ? "เปลี่ยนไฟล์" : "เลือกไฟล์";
        }

        input.addEventListener("change", render);
        input.form?.addEventListener("reset", () => setTimeout(render, 0));
        window.addEventListener("pageshow", render);

        surface.addEventListener("dragover", (event) => {
            if (!event.dataTransfer || !Array.from(event.dataTransfer.types).includes("Files")) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = input.disabled ? "none" : "copy";
            if (!input.disabled) surface.classList.add("is-dragging");
        });
        surface.addEventListener("dragleave", () => surface.classList.remove("is-dragging"));
        surface.addEventListener("drop", (event) => {
            event.preventDefault();
            surface.classList.remove("is-dragging");
            const files = event.dataTransfer?.files;
            if (input.disabled || !files?.length) return;
            if (files.length !== 1) {
                meta.textContent = "กรุณาเลือกครั้งละ 1 ไฟล์";
                return;
            }
            try {
                input.files = files;
            } catch {
                meta.textContent = "ไม่สามารถลากไฟล์นี้ได้ กรุณาคลิกเลือกไฟล์";
                return;
            }
            // ใช้ input เดิม เพื่อให้ฟอร์มตรวจข้อมูลและการครอปรูปรับเหตุการณ์ตามปกติ
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
        });
        surface.hidden = false;
        label.classList.add("is-enhanced");
        render();
    }
})();
