document.addEventListener("DOMContentLoaded", function () {
    const navLinks = document.querySelectorAll(".navbar nav a, .nav-menu a");
    const moduleNames = {
        "Patient Management": "patient",
        "Smart Appointments": "appointments",
        "Doctor Management": "doctor",
        "Pharmacy": "pharmacy",
        "Pharmacy Management": "pharmacy",
        "Laboratory": "laboratory",
        "Laboratory Services": "laboratory",
        "Bed Management": "beds",
        "Billing & Payment": "billing",
        "Telemedicine": "telemedicine"
    };

    navLinks.forEach(function (link) {
        link.addEventListener("click", function () {
            navLinks.forEach(function (item) {
                item.classList.remove("active");
            });

            this.classList.add("active");
        });
    });

    document.querySelectorAll(".service-card").forEach(function (card) {
        const title = card.querySelector("h3");
        const module = title && moduleNames[title.textContent.trim()];

        if (!module) {
            return;
        }

        card.setAttribute("role", "link");
        card.setAttribute("tabindex", "0");
        card.addEventListener("click", function () {
            window.location.href = "login.php?module=" + module;
        });
        card.addEventListener("keydown", function (event) {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                window.location.href = "login.php?module=" + module;
            }
        });
    });
});