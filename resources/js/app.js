import "../css/app.css";
import {
    MessagesSquare, ClipboardCheck, DraftingCompass, Settings2, Wrench, HardHat,
    createIcons,
    LayoutDashboard,
    FileText,
    Inbox,
    Users,
    Wallet,
    Layers,
    UserRoundCog,
    Settings,
    SquareArrowOutUpRight,
    PanelLeft,
    Search,
    Bell,
    ArrowRight,
    ChevronDown,
    ChevronsUpDown,
    CalendarDays,
    Plus,
    Files,
    CircleCheck,
    Clock3,
    CircleAlert,
    ArrowUpRight,
    ChevronRight,
    ArrowLeft,
    Download,
    Send,
    Trash2,
    X,
    Upload,
    Copy,
    Check,
    ExternalLink,
    Pencil,
    Mail,
    Ellipsis,
} from "lucide";
const icons = {
    MessagesSquare, ClipboardCheck, DraftingCompass, Settings2, Wrench, HardHat,
    LayoutDashboard,
    FileText,
    Inbox,
    Users,
    Wallet,
    Layers,
    UserRoundCog,
    Settings,
    SquareArrowOutUpRight,
    PanelLeft,
    Search,
    Bell,
    ArrowRight,
    ChevronDown,
    ChevronsUpDown,
    CalendarDays,
    Plus,
    Files,
    CircleCheck,
    Clock3,
    CircleAlert,
    ArrowUpRight,
    ChevronRight,
    ArrowLeft,
    Download,
    Send,
    Trash2,
    X,
    Upload,
    Copy,
    Check,
    ExternalLink,
    Pencil,
    Mail,
    Ellipsis,
};
createIcons({ icons });
const $ = (q) => document.querySelector(q);
for (const el of document.querySelectorAll("#menu,#shade"))
    el.onclick = () => document.body.classList.toggle("collapsed");
document.addEventListener("keydown", (e) => {
    if (
        (e.ctrlKey || e.metaKey) &&
        e.key.toLowerCase() === "k" &&
        $(".search input")
    ) {
        e.preventDefault();
        $(".search input").focus();
    }
    if (e.key === "Escape") {
        document
            .querySelectorAll("details[open]")
            .forEach((d) => (d.open = false));
        if (innerWidth <= 1000) document.body.classList.remove("collapsed");
    }
});
document.addEventListener("click", (e) => {
    for (const d of document.querySelectorAll("details[open]"))
        if (!d.contains(e.target)) d.open = false;
    const row = e.target.closest("[data-go]");
    if (row && !e.target.closest("button,a,input,select"))
        location.assign(row.dataset.go);
    const open = e.target.closest("[data-open]");
    if (open) document.getElementById(open.dataset.open).showModal();
    if (e.target.closest("[data-close]")) e.target.closest("dialog").close();
});
function curve(points, t = 0.36) {
    return points.reduce((s, [x, y], i) => {
        if (!i) return "M" + x + " " + y;
        const [a, b] = points[i - 1],
            dx = (x - a) * t;
        return (
            s +
            " C" +
            (a + dx) +
            " " +
            b +
            " " +
            (x - dx) +
            " " +
            y +
            " " +
            x +
            " " +
            y
        );
    }, "");
}
function area(id, path, start, end, base, color) {
    return (
        '<defs><linearGradient id="' +
        id +
        '" x1="0" x2="0" y1="0" y2="1"><stop stop-color="' +
        color +
        '" stop-opacity=".19"/><stop offset="100%" stop-color="' +
        color +
        '" stop-opacity=".015"/></linearGradient></defs><path d="' +
        path +
        " L" +
        end +
        " " +
        base +
        " H" +
        start +
        ' Z" fill="url(#' +
        id +
        ')"/>'
    );
}
document.querySelectorAll("[data-spark]").forEach((el, i) => {
    const v = JSON.parse(el.dataset.spark),
        lo = Math.min(...v),
        hi = Math.max(...v);
    const path = curve(
        v.map((n, j) => [
            (j * 100) / (v.length - 1),
            31 - (26 * (n - lo)) / (hi - lo || 1),
        ]),
        0.24,
    );
    el.innerHTML =
        area("fill" + i, path, 0, 100, 38, "currentColor") +
        '<path d="' +
        path +
        '" stroke="currentColor" fill="none" stroke-width="2.2" stroke-linecap="round"/>';
});
const plot = $("#plot");
function chart() {
    const [values, prev, labels] = JSON.parse(plot.dataset.values);
    const w = plot.clientWidth,
        h = plot.clientHeight,
        base = h - 25,
        start = 49,
        end = w - 7;
    const max = Math.max(...values, ...prev, 100000);
    const step = 10 ** Math.floor(Math.log10(max / 5));
    const tick = Math.ceil(max / 5 / step) * step;
    const x = (i) => start + (i * (end - start)) / (labels.length - 1);
    const y = (v) => base - ((base - 4) * v) / (tick * 5);
    const pts = values.map((v, i) => [x(i), y(v)]);
    let svg =
        '<svg width="100%" height="100%" role="img" aria-label="Monthly payments received">';
    for (let j = 0; j <= 5; j++) {
        const n = (j * tick) / 100,
            s = n >= 1e6 ? n / 1e6 + "M" : n >= 1000 ? n / 1000 + "k" : n;
        svg +=
            '<text text-anchor="end" x="' +
            (start - 11) +
            '" y="' +
            (y(j * tick) + 4) +
            '">₦' +
            s +
            '</text><path d="M' +
            start +
            " " +
            y(j * tick) +
            " H" +
            end +
            '" stroke="#dce3e8" stroke-dasharray="4 4"/>';
    }
    const line = curve(pts);
    svg +=
        area("mainFill", line, start, end, base, "#e34138") +
        '<path d="' +
        curve(prev.map((v, i) => [x(i), y(v)])) +
        '" fill="none" stroke="#aab6c1" stroke-dasharray="5 5" stroke-width="2"/><path d="' +
        line +
        '" fill="none" stroke="#d7322b" stroke-width="3"/>';
    pts.forEach(([a, b], i) => {
        svg +=
            '<circle cx="' +
            a +
            '" cy="' +
            b +
            '" r="3.6" stroke="#d7322b" fill="white" stroke-width="2.2"/>';
        if (w > 440 || i % 2 === 0 || labels.length < 10)
            svg +=
                '<text text-anchor="middle" x="' +
                a +
                '" y="' +
                (h - 2) +
                '">' +
                labels[i] +
                "</text>";
    });
    plot.innerHTML = svg + "</svg><output hidden></output>";
    const tip = plot.querySelector("output");
    pts.forEach(([a, b], i) => {
        const btn = document.createElement("button");
        btn.style.left = a + "px";
        btn.style.width =
            Math.min(48, (end - start) / (labels.length - 1)) + "px";
        const msg =
            labels[i] +
            " · ₦" +
            (values[i] / 100).toLocaleString("en-US") +
            " / ₦" +
            (prev[i] / 100).toLocaleString("en-US");
        btn.setAttribute("aria-label", msg);
        btn.onfocus =
            btn.onmouseenter =
            btn.onclick =
                () => {
                    tip.hidden = false;
                    tip.textContent = msg;
                    tip.style.left = Math.max(96, Math.min(w - 90, a)) + "px";
                    tip.style.top = b + "px";
                };
        btn.onblur = btn.onmouseleave = () => (tip.hidden = true);
        plot.append(btn);
    });
}
if (plot) new ResizeObserver(chart).observe(plot);

import "./forms.js";
import "../css/forms.css";
import "../css/enquiry.css";
import "./enquiry.js";
import "../css/install.css";
import "./install.js";
