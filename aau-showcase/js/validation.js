document.addEventListener("DOMContentLoaded", function () {

    const regForm = document.querySelector(".registration-form");

    if (regForm) {
        const pwdInput  = document.getElementById("password");
        const confInput = document.getElementById("confirm_password");

        if (pwdInput) {
            const strengthBar = document.createElement("div");
            strengthBar.style.cssText = "height:4px;border-radius:2px;margin-top:6px;margin-bottom:4px;background:#e5e7eb;overflow:hidden;";

            const fill = document.createElement("div");
            fill.style.cssText = "height:100%;border-radius:2px;width:0;transition:width .3s,background .3s;";

            strengthBar.appendChild(fill);

            const strengthLabel = document.createElement("p");
            strengthLabel.style.cssText = "font-size:12px;margin-bottom:0;color:var(--muted);";

            pwdInput.parentNode.appendChild(strengthBar);
            pwdInput.parentNode.appendChild(strengthLabel);

            pwdInput.addEventListener("input", function () {
                const v = this.value;
                let score = 0;

                if (v.length >= 8) score++;
                if (/[A-Z]/.test(v)) score++;
                if (/[a-z]/.test(v)) score++;
                if (/[0-9]/.test(v)) score++;
                if (/[^A-Za-z0-9]/.test(v)) score++;

                const levels = [
                    { w: "0%", bg: "#e5e7eb", label: "" },
                    { w: "25%", bg: "#dc2626", label: "Weak" },
                    { w: "50%", bg: "#d97706", label: "Fair" },
                    { w: "75%", bg: "#2563eb", label: "Good" },
                    { w: "100%", bg: "#16a34a", label: "Strong" },
                ];

                const lv = levels[Math.min(score, 4)];

                fill.style.width = lv.w;
                fill.style.background = lv.bg;
                strengthLabel.textContent = lv.label ? "Password strength: " + lv.label : "";
                strengthLabel.style.color = lv.bg;
            });
        }

        regForm.addEventListener("submit", function (e) {
            const pwd  = pwdInput ? pwdInput.value : "";
            const conf = confInput ? confInput.value : "";

            if (pwd.length < 8) {
                alert("Password must be at least 8 characters long.");
                e.preventDefault();
                return;
            }

            if (!/[A-Z]/.test(pwd)) {
                alert("Password must contain at least one uppercase letter.");
                e.preventDefault();
                return;
            }

            if (!/[a-z]/.test(pwd)) {
                alert("Password must contain at least one lowercase letter.");
                e.preventDefault();
                return;
            }

            if (!/[0-9]/.test(pwd)) {
                alert("Password must contain at least one digit.");
                e.preventDefault();
                return;
            }

            if (pwd !== conf) {
                alert("Passwords do not match. Please re-enter.");
                e.preventDefault();
            }
        });
    }

    document.querySelectorAll('input[type="file"]').forEach(function (input) {
        input.addEventListener("change", function () {
            const label = this.previousElementSibling;

            if (this.files && this.files[0] && label && label.tagName === "LABEL") {
                const orig = label.dataset.orig || label.textContent;
                label.dataset.orig = orig;
                label.textContent = "✓ " + this.files[0].name;
                label.style.color = "var(--success)";
            }
        });
    });

});