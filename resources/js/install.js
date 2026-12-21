const driver = document.querySelector("#install-driver");
if (driver) {
    const mysql = document.querySelector("[data-mysql]");
    const sqlite = document.querySelector("[data-sqlite]");
    const sync = () => {
        const local = driver.value === "sqlite";
        mysql.hidden = local;
        sqlite.hidden = !local;
        mysql.querySelectorAll("input").forEach((input) => {
            input.disabled = local;
            input.required = !local && input.name !== "password";
        });
    };
    driver.addEventListener("change", sync);
    sync();
}

const mailer = document.querySelector("#install-mailer");
if (mailer) {
    const key = document.querySelector("[data-resend]");
    const sync = () => {
        key.hidden = mailer.value !== "resend";
        key.querySelector("input").required = mailer.value === "resend";
    };
    mailer.addEventListener("change", sync);
    sync();
}
