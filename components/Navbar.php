<?php
include '../php/connect.php';

if (!function_exists('getUserInitials')) {
    function getUserInitials(?string $name): string
    {
        $parts = array_values(array_filter(explode(' ', trim((string) $name))));
        if (count($parts) >= 2) {
            return strtoupper($parts[0][0] . $parts[count($parts) - 1][0]);
        }
        if (count($parts) === 1) {
            return strtoupper(substr($parts[0], 0, 2));
        }
        return 'U';
    }
}

if (!function_exists('renderProfileAvatar')) {
    function renderProfileAvatar(?string $name, ?string $profileImage, string $fallbackClass = 'avatar navy'): string
    {
        $image = trim((string) $profileImage);
        if ($image !== '' && is_file(__DIR__ . '/../' . $image)) {
            return '<img src="../' . htmlspecialchars($image, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') . '" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">';
        }
        $initials = htmlspecialchars(getUserInitials($name), ENT_QUOTES, 'UTF-8');
        if ($fallbackClass === '') {
            return $initials;
        }
        return '<div class="' . htmlspecialchars($fallbackClass, ENT_QUOTES, 'UTF-8') . '">' . $initials . '</div>';
    }
}

if (!function_exists('renderWorkerOnboardingNotice')) {
    function renderWorkerOnboardingNotice(mysqli $conn, bool $showApprovalStatus = false): void
    {
        if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'worker') {
            return;
        }
        $uid = (int) $_SESSION['user_id'];
        $sql = "SELECT
                    w.Worker_id,
                    w.category_id,
                    w.year_of_experience,
                    w.bio,
                    w.id_front_photo,
                    w.id_back_photo,
                    w.past_work_photo,
                    w.validation_status,
                    (SELECT COUNT(*) FROM worker_service ws WHERE ws.worker_id = w.Worker_id) AS service_count
                FROM worker w
                WHERE w.user_id = $uid
                LIMIT 1";
        $res = mysqli_query($conn, $sql);
        $w = $res ? mysqli_fetch_assoc($res) : null;
        if (!$w) {
            return;
        }

        $validationStatus = strtolower(trim((string) ($w['validation_status'] ?? 'pending')));
        $missingProfile = empty($w['category_id']) || (int) $w['category_id'] === 0;
        $missingServices = (int) ($w['service_count'] ?? 0) === 0;
        $missingDocs = empty($w['id_front_photo']) || empty($w['id_back_photo']) || empty($w['past_work_photo']);

        $containerBaseStyle = "width:100%;box-sizing:border-box;padding:14px 18px;border-radius:12px;margin-bottom:20px;display:flex;align-items:flex-start;gap:12px;font-size:14px;line-height:1.5;";

        if ($showApprovalStatus) {
            if ($validationStatus === 'approved') {
                ?>
                <div style="<?php echo $containerBaseStyle; ?>background:#E6F1E3;border:1px solid #2F5C40;color:#1F3D2B;">
                    <div>
                        <strong style="display:block;margin-bottom:2px;">Worker Account Approved</strong>
                        Your worker registration and verification documents have been approved by the admin.
                    </div>
                </div>
                <?php
                if (!$missingProfile && !$missingServices && !$missingDocs) {
                    return;
                }
            } elseif ($validationStatus === 'rejected') {
                ?>
                <div style="<?php echo $containerBaseStyle; ?>background:#fee2e2;border:1px solid #dc2626;color:#991b1b;">
                    <div>
                        <strong style="display:block;margin-bottom:2px;">Verification Documents Rejected</strong>
                        Your submitted documents were rejected by the admin. Please upload valid documents below to apply for
                        verification again.
                    </div>
                </div>
                <?php
                return;
            }
        }

        if (!$missingProfile && !$missingServices && !$missingDocs) {
            if ($showApprovalStatus && $validationStatus === 'pending') {
                ?>
                <div style="<?php echo $containerBaseStyle; ?>background:#E6F1E3;border:1px solid #3C5A47;color:#1F3D2B;">
                    <div>
                        <strong style="display:block;margin-bottom:2px;">Verification Pending</strong>
                        Your worker documents have been submitted and are awaiting admin approval.
                    </div>
                </div>
                <?php
            }
            return;
        }

        $tasks = [];
        if ($missingProfile) {
            $tasks[] = 'complete your worker registration (category, experience, bio) in <a href="profile.php" style="color:#1F3D2B;font-weight:700;text-decoration:underline;">Profile</a>';
        }
        if ($missingServices) {
            $tasks[] = 'add your services and hourly rate in <a href="workerSchedule.php" style="color:#1F3D2B;font-weight:700;text-decoration:underline;">Services</a>';
        }
        if ($missingDocs) {
            $tasks[] = 'insert your verification documents (ID front, ID back, and past work photo) in <a href="profile.php#document-verification-form" style="color:#1F3D2B;font-weight:700;text-decoration:underline;">Profile Documents</a>';
        }
        ?>
        <div style="<?php echo $containerBaseStyle; ?>background:#E6F1E3;border:1px solid #2F5C40;color:#1F3D2B;">
            <div>
                <strong style="display:block;margin-bottom:2px;">Complete your worker registration</strong>
                Please <?php echo implode(', and ', $tasks); ?> to get verified and start receiving bookings.
            </div>
        </div>
        <?php
    }
}

if (!function_exists('syncBookingStatuses')) {
    function syncBookingStatuses(mysqli $conn): void
    {
        $colRes = mysqli_query($conn, "SHOW COLUMNS FROM booking LIKE 'status'");
        if ($colRes && ($colRow = mysqli_fetch_assoc($colRes))) {
            $type = $colRow['Type'] ?? '';
            if (strpos($type, "'cancelled'") === false || strpos($type, "'not shown up'") === false) {
                mysqli_query(
                    $conn,
                    "ALTER TABLE booking MODIFY COLUMN status ENUM('pending','approved','rejected','completed','cancelled','not shown up') DEFAULT 'pending'"
                );
            }
        }
        mysqli_query(
            $conn,
            "UPDATE booking SET status = 'not shown up' WHERE status = 'approved' AND Booking_date < NOW()"
        );
    }
}

function Navbar($active)
{
    ?>
    <style>
        .option_bar {
            --sidebar-bg: #1F3D2B;
            --sidebar-active-bg: #2F5C40;

            --sidebar-active-text: #FFFFFF;
            --sidebar-text: #C5D6C8;
            --sidebar-divider: #3C5A47;
            --sidebar-hover-bg: #2A4E37;
            --sidebar-avatar-bg: #E6F1E3;
            --sidebar-avatar-text: #24533A;
            --sidebar-logo-tile: #E6F1E3;

            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            border-right: 2px solid var(--sidebar-divider);
            background-color: var(--sidebar-bg);
            display: flex;
            flex-direction: column;
        }

        .option_bar a {
            text-decoration: none;
        }

        .option_bar .web_logo {
            display: flex;
            justify-content: center;
            padding: 20px 40px 5px;
        }

        .option_bar .web_logo .logo {
            display: flex;
            align-items: center;
            justify-content: center;
            width: auto;
            height: auto;
            border-radius: 0;
            background: none;
        }

        .option_bar .logo_img {
            width: 120px;
            max-height: 70px;
            margin: 0;
            object-fit: contain;
        }

        .option_bar .profile_link,
        .option_bar .link_profile {
            text-decoration: none;
        }

        .option_bar .profile_logo {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 50px;
            height: 50px;
            border-radius: 25px;
            background-color: var(--sidebar-avatar-bg);
            color: var(--sidebar-avatar-text);
            font-size: 13px;
            font-weight: 700;
            overflow: hidden;
            flex-shrink: 0;
        }

        .option_bar .profile_name {
            color: #FFFFFF;
        }

        .option_bar .role {
            color: var(--sidebar-text);
        }

        .option_bar .hr-line {
            background-color: var(--sidebar-divider);
        }

        .option_bar .main_tab,
        .option_bar .bottom_option {
            border-left: 7px solid transparent;
            color: var(--sidebar-text);
            transition: background-color 0.2s ease-in-out, color 0.2s ease-in-out;
        }

        .option_bar .main_tab:not(.activeNav):hover,
        .option_bar .bottom_option:hover {
            background-color: var(--sidebar-hover-bg);
        }

        .option_bar .main_tab:not(.activeNav):hover .tab_text,
        .option_bar .bottom_option:hover .tab_text {
            color: #FFFFFF;
        }

        .option_bar .activeNav {
            background-color: var(--sidebar-active-bg);
        }

        .option_bar .activeNav .tab_text {
            color: var(--sidebar-active-text);
        }

        .option_bar .tab_text {
            color: var(--sidebar-text);
        }

        .option_bar .tab_img {
            filter: brightness(0) saturate(100%) invert(86%) sepia(8%) saturate(180%) hue-rotate(78deg) brightness(91%) contrast(86%);
        }

        .option_bar .activeNav .tab_img,
        .option_bar .main_tab:not(.activeNav):hover .tab_img,
        .option_bar .bottom_option:hover .tab_img {
            filter: brightness(0) invert(1);
        }

        .option_bar .main_tab:focus-within,
        .option_bar .bottom_option:focus-within,
        .option_bar .web_logo:focus-within,
        .option_bar .profile_logo:focus-within,
        .option_bar .link_profile:focus-within {

            outline-offset: 2px;
        }

        .option_bar .tab_text:focus-visible,
        .option_bar .logo:focus-visible,
        .option_bar .link_profile:focus-visible {

            outline-offset: 3px;
        }

        .option_bar .bottom_option {
            width: 100%;
            min-height: 56px;
            margin: 0;
            padding: 0 20px;
            box-sizing: border-box;
            display: flex;
            align-items: center;
            gap: 12px;
            opacity: 1;
        }

        .option_bar .bottom_option .tab_img {
            width: 22px;
            height: 22px;
            flex: 0 0 22px;
            display: block;
        }

        .option_bar .bottom_option .tab_text {
            min-height: 22px;
            display: flex;
            align-items: center;
            line-height: 22px;
        }

        .option_bar .bottom_section {
            flex-shrink: 0;
            margin-top: auto;
            padding-bottom: 8px;
        }

        .option_bar .profile_main {
            min-height: 0;
            flex: 1;
        }

        .option_bar .main_contents {
            margin-top: 5px;
        }
    </style>
    <div class="option_bar">
        <div class="web_logo">
            <a href="landing.php" class="logo">
                <img src="../assets/logo/logo3.png" alt="" class="logo_img">
            </a>
        </div>

        <div class="userprof">
            <?php
            $nameParts = array_values(array_filter(explode(' ', trim($_SESSION['name'] ?? ''))));
            if (count($nameParts) >= 2) {
                $initials = strtoupper($nameParts[0][0] . $nameParts[count($nameParts) - 1][0]);
            } elseif (count($nameParts) === 1) {
                $initials = strtoupper(substr($nameParts[0], 0, 2));
            } else {
                $initials = 'U';
            }
            $navProfileImage = $_SESSION['profile_image'] ?? '';
            $hasNavProfileImage = !empty($navProfileImage) && is_file('../' . $navProfileImage);
            ?>
            <div class="profile_logo">
                <?php if ($hasNavProfileImage) { ?>
                    <img src="../<?php echo htmlspecialchars($navProfileImage); ?>" alt="Profile"
                        style="width:100%;height:100%;object-fit:cover;display:block;">
                <?php } else { ?>
                    <?php echo htmlspecialchars($initials); ?>
                <?php } ?>
            </div>
            <a href="../pages/profile.php" class="link_profile">
                <div class="profile_text">
                    <p class="profile_name">
                        <?php echo $_SESSION['name'] ?? "sayujya" ?>
                    </p>
                    <p class="role"><?php echo $_SESSION['role'] ?? "sayujya" ?></p>
                </div>
            </a>
        </div>
        <div class="hr-line"></div>
        <div class="profile_main">
            <div class="main_contents">
                <?php
                if (isset($_SESSION['role']) && $_SESSION['role'] == "customer") {
                    ?>
                    <div class="main_tab <?php echo $active === 'dashboard' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/home.svg" alt="" class="tab_img">
                        <a href="customer.php" class="tab_text">Home</a>
                    </div>
                    <div class="main_tab <?php echo $active === 'search' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/search black.svg" alt="" class="tab_img">
                        <a href="customerSearch.php" class="tab_text">Search</a>
                    </div>
                    <div class="main_tab <?php echo $active === 'bookings' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/calendar-week.svg" alt="" class="tab_img">
                        <a href="customerBooking.php" class="tab_text">My Bookings</a>
                    </div>
                    <div class="main_tab <?php echo $active === 'saved' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/heart.svg" alt="" class="tab_img">
                        <a href="customerSaved.php" class="tab_text">Saved Workers</a>
                    </div>
                    <?php
                }

                if (isset($_SESSION['role']) && $_SESSION['role'] == "worker") {
                    ?>
                    <div class="main_tab <?php echo $active === 'workerDashboard' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/home.svg" alt="" class="tab_img">
                        <a href="worker.php" class="tab_text">Home</a>
                    </div>
                    <div class="main_tab <?php echo $active === 'workerBookings' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/calendar-week.svg" alt="" class="tab_img">
                        <a href="workerBooking.php" class="tab_text">My Bookings</a>
                    </div>
                    <div class="main_tab <?php echo $active === 'workerSchedule' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/service.svg" alt="" class="tab_img">
                        <a href="workerSchedule.php" class="tab_text">Services</a>
                    </div>
                    <?php
                }
                if (isset($_SESSION['role']) && $_SESSION['role'] == "admin") {
                    ?>
                    <div class="main_tab <?php echo $active === 'admin' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/calendar-week.svg" alt="" class="tab_img">
                        <a href="workerBooking.php" class="tab_text">All Bookings</a>
                    </div>
                    <div class="main_tab <?php echo $active === 'adminWorker' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/worker.svg" alt="" class="tab_img">
                        <a href="adminWorker.php" class="tab_text">Workers</a>
                    </div>

                    <div class="main_tab <?php echo $active === 'adminCustomer' ? 'activeNav' : '' ?>">
                        <img src="../assets/svg/usersmany.svg" alt="" class="tab_img">
                        <a href="adminCustomer.php" class="tab_text">Customer</a>
                    </div>
                    <?php
                }
                ?>
            </div>
        </div>
        <div class="bottom_section">
            <div class="hr-line"></div>

            <div class="bottom_option">
                <img src="../assets/svg/logout.svg" alt="" class="tab_img">
                <a href="logout.php" class="tab_text">Log Out</a>
            </div>
        </div>
    </div>


    <?php
}


?>