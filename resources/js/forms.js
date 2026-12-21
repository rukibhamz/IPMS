const preview = document.querySelector("#preview");
if (preview) {
    const name = document.querySelector("[name=business_name]"),
        image = preview.querySelector("img");
    const label = preview.querySelector("strong");
    name.oninput = () => (label.textContent = name.value || "Workspace");
    const file = document.querySelector("[name=logo]"),
        remove = document.querySelector("[name=remove_logo]");
    const saved = image.getAttribute("src");
    file.onchange = () => {
        if (file.files.length && remove) remove.checked = false;
        const url = file.files.length
            ? URL.createObjectURL(file.files[0])
            : saved;
        const showLogo = !!url && !remove?.checked;
        image.hidden = !showLogo;
        label.hidden = showLogo;
        if (url) image.src = url;
    };
    if (remove)
        remove.onchange = () => {
            if (remove.checked) file.value = "";
            file.onchange();
        };
}
const faviconPreview = document.querySelector("#favicon-preview img");
if (faviconPreview) {
    const file = document.querySelector("[name=favicon]"),
        remove = document.querySelector("[name=remove_favicon]");
    const saved = faviconPreview.getAttribute("src");
    file.onchange = () => {
        if (file.files.length && remove) remove.checked = false;
        const url = file.files.length
            ? URL.createObjectURL(file.files[0])
            : saved;
        faviconPreview.hidden = !url || !!remove?.checked;
        if (url) faviconPreview.src = url;
    };
    if (remove)
        remove.onchange = () => {
            if (remove.checked) file.value = "";
            file.onchange();
        };
}
const editor = document.querySelector("#editor");
if (editor) {
    const list = editor.querySelector("#lines"),
        client = editor.elements.client_id,
        contact = editor.querySelector("fieldset");
    client.onchange = () => {
        contact.disabled = contact.hidden = client.value !== "0";
    };
    client.onchange();
    const catalog = editor.querySelector("#catalog");
    const minor = (v) => {
        const [a, b = ""] = v.split(".");
        return /^\d{1,9}$/.test(a) && /^\d{0,2}$/.test(b)
            ? BigInt(a) * 100n + BigInt(b.padEnd(2, "0"))
            : 0n;
    };
    const cash = (n) =>
        "₦" +
        (n / 100n).toLocaleString("en-US") +
        "." +
        String(n % 100n).padStart(2, "0");
    function calculate() {
        let sum = 0n,
            tax = 0n;
        Array.from(list.children).forEach((row, k) => {
            const fields = row.querySelectorAll("input");
            fields.forEach(
                (field) =>
                    (field.name = field.name.replace(
                        /items\[\d+\]/,
                        "items[" + k + "]",
                    )),
            );
            const amount =
                minor(fields[2].value) *
                BigInt(/^\d{1,3}$/.test(fields[1].value) ? fields[1].value : 0);
            if (fields[3].checked)
                tax += (amount * BigInt(editor.dataset.vat) + 5000n) / 10000n;
            sum += amount;
            row.querySelector("output").textContent = cash(amount);
            row.querySelector("button").onclick = () => {
                if (list.children.length > 1) row.remove();
                else reset(row);
                calculate();
            };
        });
        editor
            .querySelectorAll(".sums output")
            .forEach(
                (o, k) => (o.textContent = cash([sum, tax, sum + tax][k])),
            );
    }
    function reset(row, option) {
        const [d, q, p, t] = row.querySelectorAll("input");
        d.value = option?.text || "";
        q.value = 1;
        p.value = option?.dataset.price || "";
        t.checked = !option || option.dataset.tax === "1";
    }
    function add(option) {
        const first = list.firstElementChild;
        const row =
            option &&
            list.children.length === 1 &&
            !first.querySelector("input").value &&
            !first.querySelectorAll("input")[2].value
                ? first
                : first.cloneNode(true);
        reset(row, option);
        list.append(row);
        calculate();
        row.querySelector("input").focus();
    }
    editor.querySelector("#add").onclick = () => add();
    catalog.onchange = () => {
        if (catalog.value) add(catalog.selectedOptions[0]);
        catalog.value = "";
    };
    list.oninput = calculate;
    calculate();
}
