document.addEventListener("DOMContentLoaded", function () {

    const passwordFields = document.querySelectorAll(
        'input[type="password"]'
    );

    const eyeOpen = `
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round"
             stroke-linejoin="round" aria-hidden="true">
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
    `;

    const eyeClosed = `
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round"
             stroke-linejoin="round" aria-hidden="true">
            <path d="m3 3 18 18"/>
            <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
            <path d="M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8"/>
            <path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1 0 2-.2 2.8-.5"/>
        </svg>
    `;

    passwordFields.forEach(function (input) {

        let wrapper = input.parentElement;

        if (
            wrapper.classList.contains("password-wrapper") ||
            wrapper.classList.contains("password-input-wrapper")
        ) {
            if (wrapper.querySelector(".password-toggle")) {
                return;
            }
        } else {
            wrapper = document.createElement("div");
            wrapper.className = "password-wrapper";

            input.parentNode.insertBefore(wrapper, input);
            wrapper.appendChild(input);
        }

        const toggle = document.createElement("button");

        toggle.type = "button";
        toggle.className = "password-toggle";
        toggle.setAttribute("aria-label", "Show password");
        toggle.setAttribute("aria-pressed", "false");
        toggle.innerHTML = eyeOpen;

        toggle.addEventListener("click", function () {

            const isHidden = input.type === "password";

            input.type = isHidden ? "text" : "password";
            toggle.innerHTML = isHidden ? eyeClosed : eyeOpen;

            toggle.setAttribute(
                "aria-label",
                isHidden ? "Hide password" : "Show password"
            );

            toggle.setAttribute(
                "aria-pressed",
                isHidden ? "true" : "false"
            );

        });

        wrapper.appendChild(toggle);

    });


    const registerForm = document.getElementById("registerForm");

    if (registerForm) {

        const password = document.getElementById("registerPassword");
        const confirmPassword = document.getElementById("confirmPassword");

        if (password && confirmPassword) {

            function checkPassword() {

                confirmPassword.setCustomValidity(
                    confirmPassword.value !== "" &&
                    password.value !== confirmPassword.value
                        ? "Passwords do not match!"
                        : ""
                );

            }

            password.addEventListener("input", checkPassword);
            confirmPassword.addEventListener("input", checkPassword);

        }
    }


    const menuToggle = document.getElementById("menuToggle");
    const sidebar = document.querySelector(".sidebar");
    const dashboardContainer = document.querySelector(".dashboard-container");

    if (menuToggle && sidebar && dashboardContainer) {

        menuToggle.addEventListener("click", function () {

            if (window.innerWidth > 700) {
                dashboardContainer.classList.toggle("sidebar-hidden");
            } else {
                sidebar.classList.toggle("open");
            }

        });

    }


    const themeRoot = document.documentElement;
    const themeToggle = document.getElementById("themeToggle");

    let savedTheme = "dark";

    try {
        savedTheme = localStorage.getItem("smartVillageTheme") || "dark";
    } catch (error) {}

    themeRoot.classList.toggle(
        "light-theme",
        savedTheme === "light"
    );

    if (themeToggle) {

        themeToggle.checked = savedTheme === "light";

        themeToggle.addEventListener("change", function () {

            const isLight = this.checked;

            themeRoot.classList.toggle("light-theme", isLight);

            try {
                localStorage.setItem(
                    "smartVillageTheme",
                    isLight ? "light" : "dark"
                );
            } catch (error) {}

        });

    }

});