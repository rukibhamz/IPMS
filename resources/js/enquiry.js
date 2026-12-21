const timer = document.querySelector("#return-timer");
if (timer && window.self === window.top) {
    const link = document.querySelector("#return-link");
    let seconds = 10;
    timer.hidden = false;
    const interval = setInterval(() => {
        if (document.hidden) return;
        timer.querySelector("span").textContent = --seconds;
        if (seconds === 0) {
            clearInterval(interval);
            location.replace(link.href);
        }
    }, 1000);
    function cancel() {
        clearInterval(interval);
        timer.hidden = true;
    }
    timer.querySelector("button").onclick = cancel;
    window.addEventListener("pagehide", cancel, {once: true});
}

const request = document.querySelector("#request-form");
if (request) {
    const cards = [...request.querySelectorAll(".service")];
    const note = request.querySelector(".selection-note");
    function update() {
        let total = 0n, count = 0;
        for (const card of cards) {
            const choice = card.querySelector("input[type=checkbox]");
            const quantity = card.querySelector("input[type=number]");
            quantity.disabled = !choice.checked;
            quantity.required = choice.checked;
            choice.setCustomValidity("");
            if (!choice.checked) continue;
            count++;
            if (!quantity.validity.valid) {
                note.textContent = "Enter a quantity from 1 to 999.";
                return;
            }
            const cost = BigInt(card.dataset.price) * BigInt(quantity.valueAsNumber);
            total += cost + (cost * BigInt(card.dataset.vat) + 5000n) / 10000n;
        }
        const amount = (total / 100n).toLocaleString("en-US") +
            (total % 100n ? "." + String(total % 100n).padStart(2, "0") : "");
        note.textContent = count
            ? count + (count === 1 ? " service" : " services") + " selected · Estimated total ₦" + amount + " including applicable VAT"
            : "Select one or more services.";
        if (!count) cards[0].querySelector("input").setCustomValidity(note.textContent);
    }
    request.addEventListener("input", update);
    request.addEventListener("submit", (event) => {
        const widget = request.querySelector(".cf-turnstile");
        const token = request.querySelector("[name=cf-turnstile-response]");
        if (widget && !token?.value) {
            event.preventDefault();
            note.textContent = "Complete the verification before submitting.";
        }
    });
    window.addEventListener("pageshow", update);
    update();
}
