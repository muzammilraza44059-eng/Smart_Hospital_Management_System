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

    const video = document.getElementById("shms-introduction-video");
    const soundToggle = document.querySelector("[data-video-sound-toggle]");

    if (video && soundToggle) {
        const soundIcon = soundToggle.querySelector("[aria-hidden='true']");
        const soundLabel = soundToggle.querySelector("[data-video-sound-label]");

        function updateSoundButton() {
            const hasSound = !video.muted;
            soundToggle.setAttribute("aria-pressed", String(hasSound));
            soundToggle.setAttribute(
                "aria-label",
                hasSound
                    ? "Turn introduction video sound off"
                    : "Turn introduction video sound on"
            );

            if (soundIcon) {
                soundIcon.textContent = hasSound ? "🔊" : "🔇";
            }

            if (soundLabel) {
                soundLabel.textContent = hasSound ? "Turn sound off" : "Turn sound on";
            }
        }

        soundToggle.addEventListener("click", function () {
            const enableSound = video.muted;
            video.muted = !enableSound;

            if (enableSound) {
                video.volume = 1;
                video.play().then(function () {
                    updateSoundButton();
                }).catch(function () {
                    video.muted = true;
                    video.volume = 1;
                    updateSoundButton();
                    soundToggle.setAttribute(
                        "aria-label",
                        "The browser blocked video sound. Please try again."
                    );
                    if (soundLabel) {
                        soundLabel.textContent = "Sound blocked";
                    }
                });
            } else {
                updateSoundButton();
            }
        });

        video.addEventListener("volumechange", updateSoundButton);
        updateSoundButton();
    }
});
