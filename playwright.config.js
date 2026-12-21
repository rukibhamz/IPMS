import { defineConfig } from "@playwright/test";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import { writeFileSync } from "node:fs";
const db = resolve("database", "ui-" + randomUUID() + ".sqlite");
if (!process.env.TEST_WORKER_INDEX) writeFileSync(db, "", { flag: "wx" });
const baseURL = "http://127.0.0.1:8119";
export default defineConfig({
    testDir: "./tests/ui",
    workers: 1,
    timeout: 120000,
    use: {
        baseURL,
        launchOptions: {
            executablePath:
                process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        },
    },
    webServer: {
        command:
            "php artisan migrate --seed --force && php artisan serve --host=127.0.0.1 --port=8119 --no-reload",
        url: baseURL + "/up",
        timeout: 120000,
        env: {
            DB_CONNECTION: "sqlite",
            DB_DATABASE: db,
            APP_ENV: "local",
            APP_DEBUG: "false",
            APP_URL: baseURL,
            QUEUE_CONNECTION: "sync",
            MAIL_MAILER: "array",
            LOCAL_DEMO: "true",
            TURNSTILE_SECRET: "",
            TURNSTILE_SITE_KEY: "",
        },
    },
});
