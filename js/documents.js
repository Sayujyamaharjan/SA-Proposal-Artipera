const BASEURL = "https://proposal.test/";
const documentForm = document.getElementById("document-verification-form");

documentForm.addEventListener("submit", (e) => {
    e.preventDefault();

    const documentFormData = new FormData(documentForm);
    documentFormData.append("action", "add_document");
    const data = Object.fromEntries(documentFormData.entries());
    console.log(data);
    let error = false;
    for (const [key, value] of documentFormData.entries()) {
        if (value instanceof File) {
            if (value.size === 0) {
                error = true;
            }
            continue;
        }

        if (!value?.toString().trim()) {
            error = true;
        }
    }

    console.log(data);
    if (error) {
        Swal.fire({
            title: "Error",
            text: "Don't leave any fields empty.",
        });
        return;
    }

    const xhr = new XMLHttpRequest();

    xhr.open("POST", `${BASEURL}api/document.php`, true);
    xhr.onload = function () {
        if (xhr.status >= 200 && xhr.status < 300) {
            try {
                const response = JSON.parse(xhr.responseText);
                console.log("Parsed response:", response);
                if (response.success) {
                    Swal.fire({
                        title: "Success",
                        text: "Documents submitted successfully.",
                        confirmButtonText: "OK",
                    });
                } else {
                    Swal.fire({
                        title: "Error",
                        text: response.message || "Something went wrong.",
                    });
                }
            } catch (err) {
                console.error("JSON Parse Error:", err);
                console.error("Raw response:", xhr.responseText);

                Swal.fire({
                    icon: "error",
                    title: "Error",
                    text: "Invalid server response.",
                });
            }
        } else {
            console.error("HTTP Error:", xhr.status);
            console.error("Server response:", xhr.responseText);

            Swal.fire({
                icon: "error",
                title: "Server Error",
                text: `Server error: ${xhr.status}`,
            });
        }
    };

    xhr.onerror = function () {
        console.error("Network Error");
        Swal.fire({
            title: "Connection Error",
            text: "Unable to connect to the server.",
        });
    };

    xhr.send(documentFormData);
});
