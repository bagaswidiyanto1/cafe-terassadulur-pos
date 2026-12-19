import "./bootstrap";

import Alpine from "alpinejs";
import focus from "@alpinejs/focus";
import { kasirApp } from "./kasir";

window.Alpine = Alpine;
Alpine.plugin(focus);

Alpine.data("kasirApp", kasirApp);

// CSRF untuk semua request Axios
const token = document.querySelector('meta[name="csrf-token"]')?.content;
if (token) {
    window.axios.defaults.headers.common["X-CSRF-TOKEN"] = token;
}
window.axios.defaults.headers.common["X-Requested-With"] = "XMLHttpRequest";

Alpine.start();
