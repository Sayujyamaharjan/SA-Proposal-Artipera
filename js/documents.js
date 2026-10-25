const documentForm = document.getElementById("document-verification-form");

if (documentForm) {
    documentForm.addEventListener("submit", (e) => {
        e.preventDefault();

        const documentFormData = new FormData(documentForm);
        documentFormData.append("action", "add_document");

        const requiredFields = ["id_front_photo", "id_back_photo", "past_work_photo"];
        let missing = false;
        for (const field of requiredFields) {
            const file = documentFormData.get(field);
            if (!(file instanceof File) || file.size === 0) {
                missing = true;
                break;
            }
        }

        if (missing) {
            Toast("Please select all 3 images (ID front, ID back, and past work).", "Error");
            return;
        }

        const xhr = new XMLHttpRequest();
        xhr.open("POST", "../API/document.php", true);

        xhr.onload = function () {
            try {
                const response = JSON.parse(xhr.responseText);
                if (xhr.status >= 200 && xhr.status < 300 && (response.success || (response.status >= 200 && response.status < 300))) {
                    Toast(response.message || "Documents submitted successfully.", "Success", true);
                } else {
                    Toast(response.message || "Something went wrong.", "Error");
                }
            } catch (err) {
                console.error("JSON Parse Error:", err);
                console.error("Raw response:", xhr.responseText);
                Toast("Invalid server response.", "Error");
            }
        };

        xhr.onerror = function () {
            Toast("Unable to connect to the server.", "Error");
        };

        xhr.send(documentFormData);
    });
}

function Toast(message, type, reloadOnConfirm = false) {
    if (typeof Swal !== "undefined") {
        Swal.fire({
            text: message,
            icon: type === "Success" ? "success" : "error",
            confirmButtonText: "OK"
        }).then(() => {
            if (reloadOnConfirm) {
                window.location.reload();
            }
        });
    } else {
        alert(message);
        if (reloadOnConfirm) {
            window.location.reload();
        }
    }
}
