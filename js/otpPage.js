import { AddText } from "./addText.js";
// import { Toast } from "../../utils/toast.js";

export const HandleOtp = () => {
    const container = document.getElementById("otp-container");
    const submitOtpButton = document.getElementById("submit_otp");
    if (!container) return;

    const params = new URLSearchParams(window.location.search);
    const inputs = document.querySelectorAll(".passcode-digit");
    const expires_on = params.get("expires_on");
    const request_id = params.get("request_id");
    const email = params.get("email");
    const expiresTime = new Date(Number(expires_on) * 1000);

    const timer = setInterval(() => {
        const isActive = updateCountdown(expiresTime);
        if (!isActive) {
            clearInterval(timer);
        }
    }, 1000);

    AddText("#requestIdOnText", request_id);
    AddText("#emailReadOnly", email);
    updateCountdown(expiresTime);
    handleInputChange(inputs);

    submitOtpButton.addEventListener("click", async () => {
        const passcode = [...inputs].map((input) => input.value).join("");
        if (passcode.length !== 6) {
            showOtpAlert("Please enter the 6-digit OTP code.", "error");
            return;
        }

        submitOtpButton.disabled = true;
        try {
            let otpData = new FormData();
            otpData.append("action", "otp_verification");
            otpData.append("otp_code", passcode);

            let res = await fetch("../API/auth.php", {
                method: "POST",
                body: otpData,
            });
            let data = await res.json();
            if (!data.error) {
                await showOtpAlert(data.message || "Account created successfully.", "success");
                window.location.href = "login.php";
            } else {
                await showOtpAlert(data.message || "Invalid OTP.", "error");
            }
        } catch (error) {
            console.error(error);
            await showOtpAlert("Something went wrong. Please try again.", "error");
        } finally {
            submitOtpButton.disabled = false;
        }
    });
};

function showOtpAlert(message, icon) {
    if (typeof Swal !== "undefined") {
        return Swal.fire({
            text: message,
            icon: icon,
            confirmButtonText: "OK"
        });
    }
    alert(message);
    return Promise.resolve();
}
function handleInputChange(inputs) {
    inputs.forEach((input, index) => {
        // Select old value when clicking/focusing an input
        input.addEventListener("focus", () => {
            input.select();
        });

        input.addEventListener("input", () => {
            input.value = input.value.replace(/[^0-9]/g, "").slice(0, 1);

            if (input.value) {
                const nextInput = inputs[index + 1];

                if (nextInput) {
                    nextInput.focus();
                }
            }
        });

        input.addEventListener("keydown", (event) => {
            if (event.key === "Backspace") {
                if (input.value) {
                    input.value = "";
                    return;
                }

                const previousInput = inputs[index - 1];

                if (previousInput) {
                    previousInput.value = "";
                    previousInput.focus();
                }
            }
        });
    });
}

function updateCountdown(expiresTime) {
    const now = new Date();

    const difference = expiresTime.getTime() - now.getTime();

    if (difference <= 0) {
        AddText("#expiresOnText", "Expired");
        // Toast("OTP Expired", "Error");
        setTimeout(() => {
            // window.location.href = `https://project.test/pages/signup.php?page_title=Customer`;
        }, 1000);
        return false;
    }

    const totalSeconds = Math.floor(difference / 1000);
    const minutesLeft = Math.floor(totalSeconds / 60);
    const secondsLeft = totalSeconds % 60;

    AddText(
        "#expiresOnText",
        `${minutesLeft}:${String(secondsLeft).padStart(2, "0")}`,
    );

    return true;
}
HandleOtp();
