<?php
include '../php/authGuard.php';
include "../components/Navbar.php";
$user_id = (int) $_SESSION['user_id'];

$ensureColumn = function (mysqli $conn, string $column): void {
    $check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE '$column'");
    if ($check && mysqli_num_rows($check) === 0) {
        mysqli_query($conn, "ALTER TABLE users ADD COLUMN $column DATETIME NULL DEFAULT NULL");
    }
};
$ensureColumn($conn, 'profile_updated_at');

$flashMessage = '';
$flashType = 'success';
if (isset($_SESSION['profile_flash'])) {
    $flashMessage = $_SESSION['profile_flash']['message'] ?? '';
    $flashType = $_SESSION['profile_flash']['type'] ?? 'success';
    unset($_SESSION['profile_flash']);
}

function getCooldownDaysLeft(?string $lastUpdated, int $cooldownDays = 90): int
{
    if (empty($lastUpdated)) {
        return 0;
    }
    $timestamp = strtotime($lastUpdated);
    if ($timestamp === false) {
        return 0;
    }
    $cooldownSeconds = $cooldownDays * 86400;
    $elapsed = time() - $timestamp;
    if ($elapsed >= $cooldownSeconds) {
        return 0;
    }
    return (int) ceil(($cooldownSeconds - $elapsed) / 86400);
}

$sql = "SELECT
            u.*,
            w.Worker_id,
            w.category_id,
            w.year_of_experience,
            w.bio,
            w.id_front_photo,
            w.id_back_photo,
            w.past_work_photo,
            w.validation_status
        FROM users u
        LEFT JOIN worker w
            ON u.user_id = w.user_id
        WHERE u.user_id = '$user_id'";

$result = mysqli_query($conn, $sql);
$user = mysqli_fetch_assoc($result);

$workerTotalRating = '0.0';
$workerReviewCount = 0;
if (isset($_SESSION['role']) && $_SESSION['role'] === 'worker' && !empty($user['Worker_id'])) {
    $wId = (int) $user['Worker_id'];
    $ratingStmt = mysqli_prepare($conn, "SELECT ROUND(AVG(Rating), 1) AS avg_rating, COUNT(*) AS review_count FROM review WHERE Worker_id = ?");
    if ($ratingStmt) {
        mysqli_stmt_bind_param($ratingStmt, "i", $wId);
        mysqli_stmt_execute($ratingStmt);
        $ratingRes = mysqli_stmt_get_result($ratingStmt);
        $ratingRow = mysqli_fetch_assoc($ratingRes);
        mysqli_stmt_close($ratingStmt);
        $workerReviewCount = (int) ($ratingRow['review_count'] ?? 0);
        if ($workerReviewCount > 0 && $ratingRow['avg_rating'] !== null) {
            $workerTotalRating = number_format((float) $ratingRow['avg_rating'], 1);
        }
    }
}

$profileCooldownDays = getCooldownDaysLeft($user['profile_updated_at'] ?? null, 30);
if (!empty($user['profile_image'])) {
    $_SESSION['profile_image'] = $user['profile_image'];
}

if (isset($_POST['save_profile'])) {
    if ($profileCooldownDays > 0) {
        $_SESSION['profile_flash'] = [
            'message' => "You can only update your profile details once every 30 days. Please wait {$profileCooldownDays} day(s).",
            'type' => 'error'
        ];
        header("Location: profile.php");
        exit();
    }

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $profileImageToSave = $user['profile_image'] ?? 'default.jpg';

    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['profile_flash'] = [
                'message' => 'Failed to upload profile picture. Please try again.',
                'type' => 'error'
            ];
            header("Location: profile.php");
            exit();
        }

        if ($_FILES['profile_image']['size'] > 5 * 1024 * 1024) {
            $_SESSION['profile_flash'] = [
                'message' => 'Profile picture must be 5MB or smaller.',
                'type' => 'error'
            ];
            header("Location: profile.php");
            exit();
        }

        $tmpFile = $_FILES['profile_image']['tmp_name'];
        $imageInfo = @getimagesize($tmpFile);
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif'
        ];

        if ($imageInfo === false || !isset($allowedTypes[$imageInfo['mime']])) {
            $_SESSION['profile_flash'] = [
                'message' => 'Invalid image format. Allowed: JPG, PNG, WEBP, GIF.',
                'type' => 'error'
            ];
            header("Location: profile.php");
            exit();
        }

        $uploadDir = __DIR__ . '/../uploads/profile_images';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            $_SESSION['profile_flash'] = [
                'message' => 'Failed to prepare upload directory.',
                'type' => 'error'
            ];
            header("Location: profile.php");
            exit();
        }

        $extension = $allowedTypes[$imageInfo['mime']];
        $fileName = 'profile_' . $user_id . '_' . uniqid() . '.' . $extension;
        $destination = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file($tmpFile, $destination)) {
            $_SESSION['profile_flash'] = [
                'message' => 'Failed to save profile picture.',
                'type' => 'error'
            ];
            header("Location: profile.php");
            exit();
        }

        $oldProfileImage = $user['profile_image'] ?? '';
        if (!empty($oldProfileImage) && strpos($oldProfileImage, 'uploads/profile_images/') === 0 && is_file('../' . $oldProfileImage)) {
            @unlink('../' . $oldProfileImage);
        }

        $profileImageToSave = 'uploads/profile_images/' . $fileName;
    }

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE users SET name = ?, email = ?, phone = ?, address = ?, profile_image = ?, profile_updated_at = NOW() WHERE user_id = ?"
    );
    mysqli_stmt_bind_param($stmt, "sssssi", $name, $email, $phone, $address, $profileImageToSave, $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['name'] = $name;
    $_SESSION['email'] = $email;
    $_SESSION['profile_image'] = $profileImageToSave;

    if ($_SESSION['role'] == 'worker') {
        $category_id = (int) ($_POST['category_id'] ?? 0);
        $year_of_experience = (int) ($_POST['experience'] ?? 0);
        $bio = trim($_POST['bio'] ?? '');

        $wStmt = mysqli_prepare(
            $conn,
            "UPDATE worker SET category_id = ?, year_of_experience = ?, bio = ? WHERE user_id = ?"
        );
        mysqli_stmt_bind_param($wStmt, "iisi", $category_id, $year_of_experience, $bio, $user_id);
        mysqli_stmt_execute($wStmt);
        mysqli_stmt_close($wStmt);
    }

    $_SESSION['profile_flash'] = [
        'message' => 'Profile details changed successfully.',
        'type' => 'success'
    ];
    header("Location: profile.php");
    exit();
}

if (isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        empty($current_password) ||
        empty($new_password) ||
        empty($confirm_password)
    ) {
        $_SESSION['profile_flash'] = [
            'message' => 'Please fill in all password fields.',
            'type' => 'error'
        ];
        header("Location: profile.php");
        exit();
    }

    $pStmt = mysqli_prepare($conn, "SELECT password FROM users WHERE user_id = ?");
    mysqli_stmt_bind_param($pStmt, "i", $user_id);
    mysqli_stmt_execute($pStmt);
    $pRes = mysqli_stmt_get_result($pStmt);
    $user_data = mysqli_fetch_assoc($pRes);
    mysqli_stmt_close($pStmt);

    if (!$user_data || !password_verify($current_password, $user_data['password'])) {
        $_SESSION['profile_flash'] = [
            'message' => 'Current password is incorrect.',
            'type' => 'error'
        ];
        header("Location: profile.php");
        exit();
    } elseif ($new_password !== $confirm_password) {
        $_SESSION['profile_flash'] = [
            'message' => 'New password and confirm password do not match.',
            'type' => 'error'
        ];
        header("Location: profile.php");
        exit();
    } elseif (
        strlen($new_password) < 8 ||
        !preg_match('/[0-9]/', $new_password) ||
        !preg_match('/[^A-Za-z0-9]/', $new_password)
    ) {
        $_SESSION['profile_flash'] = [
            'message' => 'Password must be at least 8 characters long and contain a number and a special character.',
            'type' => 'error'
        ];
        header("Location: profile.php");
        exit();
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        $uStmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($uStmt, "si", $hashed_password, $user_id);
        mysqli_stmt_execute($uStmt);
        mysqli_stmt_close($uStmt);

        $_SESSION['profile_flash'] = [
            'message' => 'Password changed successfully.',
            'type' => 'success'
        ];
        header("Location: profile.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link rel="stylesheet" href="../css/worker.css">
    <script src="../assets/plugins/sweetalert2/sweetalert2.all.min.js"></script>
</head>

<body>
    <?php Navbar("workerProfile") ?>
    <div class="dashboard_right_profile">
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'worker' && function_exists('renderWorkerOnboardingNotice')) {
            renderWorkerOnboardingNotice($conn, true);
        } ?>
        <div class="profile_left">
            <div class="profile_userprof">
                <p class="info">Profile Information</p>
                <?php
                $profileNameParts = array_values(array_filter(explode(' ', trim($user['name'] ?? ''))));
                if (count($profileNameParts) >= 2) {
                    $profileInitials = strtoupper($profileNameParts[0][0] . $profileNameParts[count($profileNameParts) - 1][0]);
                } elseif (count($profileNameParts) === 1) {
                    $profileInitials = strtoupper(substr($profileNameParts[0], 0, 2));
                } else {
                    $profileInitials = 'U';
                }
                $hasProfileImage = !empty($user['profile_image']) && is_file('../' . $user['profile_image']);
                ?>
                <form method="POST" enctype="multipart/form-data" class="profile_form" id="profile-update-form">
                    <input type="hidden" name="save_profile" value="1">
                    <div class="profile_top">
                        <div class="profile_logo_worker">
                            <img id="profilePreviewImg"
                                src="<?php echo $hasProfileImage ? '../' . htmlspecialchars($user['profile_image']) : ''; ?>"
                                alt="Profile Picture"
                                style="<?php echo $hasProfileImage ? 'display:block;' : 'display:none;'; ?>width:100%;height:100%;object-fit:cover;border-radius:50%;">
                            <span id="profileInitials"
                                style="<?php echo $hasProfileImage ? 'display:none;' : 'display:inline;'; ?>">
                                <?php echo htmlspecialchars($profileInitials); ?>
                            </span>
                        </div>
                        <div class="change_photo">
                            <input type="file" name="profile_image" id="profileImageInput" accept="image/*" hidden <?php echo $profileCooldownDays > 0 ? 'disabled' : ''; ?>>
                            <button type="button" class="photo_btn" id="changePhotoBtn" <?php echo $profileCooldownDays > 0 ? 'disabled style="opacity:0.6;cursor:not-allowed;"' : ''; ?>>Change Photo</button>
                            <span id="selectedPhotoName" style="font-size:12px;color:#6b7280;"></span>
                        </div>
                    </div>
                    <?php if (isset($_SESSION['role']) && $_SESSION['role'] == "worker") { ?>
                        <div
                            style="display:flex;align-items:center;justify-content:space-between;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 16px;">
                            <div>
                                <div
                                    style="font-size:12px;color:#64748b;font-weight:600;text-transform:uppercase;letter-spacing:0.04em;">
                                    Total Rating</div>
                                <div style="font-size:18px;font-weight:700;color:#1e293b;margin-top:2px;">
                                    <span style="color:#f59e0b;">&#9733;</span>
                                    <?php echo htmlspecialchars($workerTotalRating); ?> / 5.0
                                </div>
                            </div>
                            <div style="font-size:13px;color:#64748b;font-weight:500;">
                                <?php echo $workerReviewCount; ?>
                                <?php echo $workerReviewCount === 1 ? 'review' : 'reviews'; ?>
                            </div>
                        </div>
                    <?php } ?>
                    <div class="input_group">
                        <label>Full Name</label>
                        <input type="text" name="name" value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>">
                    </div>
                    <div class="input_group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                    </div>
                    <div class="input_group">
                        <label>Phone</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    <div class="input_group">
                        <label for="locate">Address</label>
                        <select name="address" id="locate" placeholder="">
                            <option value="" selected disabled hidden>Select Location</option>
                            <option value="Kathmandu" <?php echo $user['address'] == 'Kathmandu' ? 'selected' : '' ?>>
                                Kathmandu</option>
                            <option value="Lalitpur" <?php echo $user['address'] == 'Lalitpur' ? 'selected' : '' ?>>
                                Lalitpur</option>
                            <option value="Bhaktapur" <?php echo $user['address'] == 'Bhaktapur' ? 'selected' : '' ?>>
                                Bhaktapur</option>
                            <option value="Pokhara" <?php echo $user['address'] == 'Pokhara' ? 'selected' : '' ?>>Pokhara
                            </option>
                            <option value="Chitwan" <?php echo $user['address'] == 'Chitwan' ? 'selected' : '' ?>>Chitwan
                            </option>
                            <option value="Butwal" <?php echo $user['address'] == 'Butwal' ? 'selected' : '' ?>>Butwal
                            </option>
                            <option value="Dharan" <?php echo $user['address'] == 'Dharan' ? 'selected' : '' ?>>Dharan
                            </option>
                            <option value="Biratnagar" <?php echo $user['address'] == 'Biratnagar' ? 'selected' : '' ?>>
                                Biratnagar</option>
                            <option value="Janakpur" <?php echo $user['address'] == 'Janakpur' ? 'selected' : '' ?>>
                                Janakpur</option>
                            <option value="Hetauda" <?php echo $user['address'] == 'Hetauda' ? 'selected' : '' ?>>Hetauda
                            </option>
                            <option value="Nepalgunj" <?php echo $user['address'] == 'Nepalgunj' ? 'selected' : '' ?>>
                                Nepalgunj</option>
                            <option value="Itahari" <?php echo $user['address'] == 'Itahari' ? 'selected' : '' ?>>Itahari
                            </option>
                            <option value="Dhangadhi" <?php echo $user['address'] == 'Dhangadhi' ? 'selected' : '' ?>>
                                Dhangadhi</option>
                            <option value="Tulsipur" <?php echo $user['address'] == 'Tulsipur' ? 'selected' : '' ?>>
                                Tulsipur</option>
                            <option value="Banepa" <?php echo $user['address'] == 'Banepa' ? 'selected' : '' ?>>Banepa
                            </option>
                            <option value="Dhulikhel" <?php echo $user['address'] == 'Dhulikhel' ? 'selected' : '' ?>>
                                Dhulikhel</option>
                            <option value="Bharatpur" <?php echo $user['address'] == 'Bharatpur' ? 'selected' : '' ?>>
                                Bharatpur</option>
                            <option value="Gorkha" <?php echo $user['address'] == 'Gorkha' ? 'selected' : '' ?>>Gorkha
                            </option>
                            <option value="Ilam" <?php echo $user['address'] == 'Ilam' ? 'selected' : '' ?>>Ilam</option>
                            <option value="Surkhet" <?php echo $user['address'] == 'Surkhet' ? 'selected' : '' ?>>Surkhet
                            </option>
                        </select>
                    </div>
                    <?php if (isset($_SESSION['role']) && $_SESSION['role'] == "worker") { ?>
                        <div class="input_group">
                            <label for="worker_category">Category</label>
                            <select name="category_id" id="worker_category" placeholder="">
                                <option value="" selected disabled hidden>Select your category</option>
                                <option value="1" <?php echo $user['category_id'] == 1 ? 'selected' : '' ?>>Electrician
                                </option>
                                <option value="2" <?php echo $user['category_id'] == 2 ? 'selected' : '' ?>>Plumber</option>
                                <option value="3" <?php echo $user['category_id'] == 3 ? 'selected' : '' ?>>Painter</option>
                                <option value="4" <?php echo $user['category_id'] == 4 ? 'selected' : '' ?>>Mechanic</option>
                                <option value="5" <?php echo $user['category_id'] == 5 ? 'selected' : '' ?>>Carpenter
                                </option>
                            </select>
                        </div>
                        <div class="input_group">
                            <label>Experience</label>
                            <input type="text" name="experience"
                                value="<?php echo htmlspecialchars(($user['year_of_experience'] ?? 0) . ' years'); ?>">
                        </div>
                        <div class="input_group">
                            <label>Bio</label>
                            <textarea name="bio"><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                        </div>
                    <?php } ?>
                    <button class="save_btn_profile" type="submit" name="save_profile" <?php echo $profileCooldownDays > 0 ? 'disabled style="opacity:0.6;cursor:not-allowed;"' : ''; ?>>
                        Save Changes
                    </button>
                    <?php if ($profileCooldownDays > 0) { ?>
                        <p style="color:#dc2626;font-size:13px;margin-top:8px;">
                            Profile details can be updated again in <?php echo $profileCooldownDays; ?> day(s) (30-day
                            cooldown).
                        </p>
                    <?php } ?>
                </form>
            </div>
        </div>
        <div class="profile_right">
            <div class="profile_right_top">
                <h2>Change Password</h2>
                <form method="POST" class="profile_form">
                    <div class="input_group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" placeholder="••••••••" required>
                    </div>
                    <div class="input_group">
                        <label>New Password</label>
                        <input type="password" name="new_password" placeholder="••••••••" required>
                    </div>
                    <div class="input_group">
                        <label>Confirm Password</label>
                        <input type="password" name="confirm_password" placeholder="••••••••" required>
                    </div>
                    <button class="update_btn" type="submit" name="change_password">
                        Update Password
                    </button>
                </form>
            </div>
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] == "worker") { ?>
                <form class="documents_container" id="document-verification-form">
                    <div class="document_item">
                        <span>Upload Documents To get Verified</span>
                    </div>
                    <label for="documentUpload1" class="upload_box">
                        <div class="upload_content">
                            <p><?php echo !empty($user['id_front_photo']) ? '✓ ID front photo uploaded (click to replace)' : 'ID front photo'; ?>
                            </p>
                        </div>
                    </label>
                    <input type="file" id="documentUpload1" accept="image/*" hidden name="id_front_photo">
                    <?php if (!empty($user['id_front_photo'])) { ?>
                        <div class="submitted_doc_card">
                            <div class="submitted_doc_info">
                                <?php if (is_file('../' . $user['id_front_photo'])) { ?>
                                    <img src="../<?php echo htmlspecialchars($user['id_front_photo']); ?>" alt="ID Front"
                                        class="submitted_doc_thumb">
                                <?php } ?>
                                <div class="submitted_doc_meta">
                                    <span class="submitted_doc_title">ID Front</span>
                                    <span class="submitted_doc_badge">✓ Uploaded</span>
                                </div>
                            </div>
                            <a href="../<?php echo htmlspecialchars($user['id_front_photo']); ?>" target="_blank"
                                class="submitted_doc_btn">View</a>
                        </div>
                    <?php } ?>

                    <label for="documentUpload2" class="upload_box">
                        <div class="upload_content">
                            <p><?php echo !empty($user['id_back_photo']) ? '✓ ID back photo uploaded (click to replace)' : 'ID back photo'; ?>
                            </p>
                        </div>
                    </label>
                    <input type="file" id="documentUpload2" accept="image/*" hidden name="id_back_photo">
                    <?php if (!empty($user['id_back_photo'])) { ?>
                        <div class="submitted_doc_card">
                            <div class="submitted_doc_info">
                                <?php if (is_file('../' . $user['id_back_photo'])) { ?>
                                    <img src="../<?php echo htmlspecialchars($user['id_back_photo']); ?>" alt="ID Back"
                                        class="submitted_doc_thumb">
                                <?php } ?>
                                <div class="submitted_doc_meta">
                                    <span class="submitted_doc_title">ID Back</span>
                                    <span class="submitted_doc_badge">✓ Uploaded</span>
                                </div>
                            </div>
                            <a href="../<?php echo htmlspecialchars($user['id_back_photo']); ?>" target="_blank"
                                class="submitted_doc_btn">View</a>
                        </div>
                    <?php } ?>

                    <label for="documentUpload3" class="upload_box">
                        <div class="upload_content">
                            <p><?php echo !empty($user['past_work_photo']) ? '✓ Past work photo uploaded (click to replace)' : 'Past work photo'; ?>
                            </p>
                        </div>
                    </label>
                    <input type="file" id="documentUpload3" accept="image/*" hidden name="past_work_photo">
                    <?php if (!empty($user['past_work_photo'])) { ?>
                        <div class="submitted_doc_card">
                            <div class="submitted_doc_info">
                                <?php if (is_file('../' . $user['past_work_photo'])) { ?>
                                    <img src="../<?php echo htmlspecialchars($user['past_work_photo']); ?>" alt="Past Work"
                                        class="submitted_doc_thumb">
                                <?php } ?>
                                <div class="submitted_doc_meta">
                                    <span class="submitted_doc_title">Past Work</span>
                                    <span class="submitted_doc_badge">✓ Uploaded</span>
                                </div>
                            </div>
                            <a href="../<?php echo htmlspecialchars($user['past_work_photo']); ?>" target="_blank"
                                class="submitted_doc_btn">View</a>
                        </div>
                    <?php } ?>

                    <input type="submit" value="Submit" class="document">
                </form>
                <?php
            }
            ?>
        </div>
    </div>
    <script>
        const changePhotoBtn = document.getElementById("changePhotoBtn");
        const profileImageInput = document.getElementById("profileImageInput");
        const profilePreviewImg = document.getElementById("profilePreviewImg");
        const profileInitials = document.getElementById("profileInitials");
        const selectedPhotoName = document.getElementById("selectedPhotoName");

        if (changePhotoBtn && profileImageInput) {
            changePhotoBtn.addEventListener("click", function () {
                profileImageInput.click();
            });

            profileImageInput.addEventListener("change", function () {
                if (this.files && this.files[0]) {
                    const file = this.files[0];
                    if (selectedPhotoName) {
                        selectedPhotoName.textContent = file.name;
                    }
                    const reader = new FileReader();
                    reader.onload = function (event) {
                        if (profilePreviewImg) {
                            profilePreviewImg.src = event.target.result;
                            profilePreviewImg.style.display = "block";
                        }
                        if (profileInitials) {
                            profileInitials.style.display = "none";
                        }
                    };
                    reader.readAsDataURL(file);
                }
            });
        }

        const profileForm = document.getElementById("profile-update-form");
        let profileConfirmed = false;
        if (profileForm) {
            profileForm.addEventListener("submit", function (e) {
                if (profileConfirmed) {
                    return;
                }
                e.preventDefault();
                Swal.fire({
                    title: "Are you sure?",
                    text: "You can only update your profile details once every 30 days. Do you want to save these changes?",
                    icon: "warning",
                    showCancelButton: true,
                    confirmButtonText: "Yes",
                    cancelButtonText: "No",
                    confirmButtonColor: "#f4a71d",
                    cancelButtonColor: "#6b7280"
                }).then((result) => {
                    if (result.isConfirmed) {
                        profileConfirmed = true;
                        profileForm.submit();
                    }
                });
            });
        }

        const doc1 = document.getElementById("documentUpload1");
        if (doc1) {
            doc1.addEventListener("change", function () {
                if (this.files.length > 0) {
                    this.previousElementSibling.querySelector("p").innerHTML = "✓ Document Uploaded";
                }
            });
        }

        const doc2 = document.getElementById("documentUpload2");
        if (doc2) {
            doc2.addEventListener("change", function () {
                if (this.files.length > 0) {
                    this.previousElementSibling.querySelector("p").innerHTML = "✓ Document Uploaded";
                }
            });
        }

        const doc3 = document.getElementById("documentUpload3");
        if (doc3) {
            doc3.addEventListener("change", function () {
                if (this.files.length > 0) {
                    this.previousElementSibling.querySelector("p").innerHTML = "✓ Document Uploaded";
                }
            });
        }
    </script>
    <script src="../js/documents.js"></script>
    <?php if ($flashMessage !== '') { ?>
        <script>
            Swal.fire({
                text: <?php echo json_encode($flashMessage); ?>,
                icon: <?php echo json_encode($flashType); ?>,
                confirmButtonText: "OK"
            });
        </script>
    <?php } ?>
</body>

</html>