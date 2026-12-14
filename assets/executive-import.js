(() => {
    for (const form of document.querySelectorAll('form')) {
        if (!form.querySelector('[name="pick[]"], [name^="org_map["]')) continue;
        form.addEventListener("formdata", ({ formData }) => {
            if (form.querySelector('[name="pick[]"]')) {
                const picks = formData.getAll("pick[]");
                formData.delete("pick[]");
                formData.set("pick_payload", JSON.stringify(picks));
            }
            const organizations = {};
            for (const name of [...formData.keys()]) {
                const match = /^org_map\[([a-f0-9]{64})\]$/.exec(name);
                if (!match) continue;
                organizations[match[1]] = formData.get(name);
                formData.delete(name);
            }
            if (Object.keys(organizations).length) formData.set("org_map_payload", JSON.stringify(organizations));
        });
    }
})();
