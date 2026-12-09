<?php
/* Profile button with the user's first name. Included inside .nav-actions when logged in. */
$navFullName = "";
foreach (array("firstname", "username") as $navKey) {
    if (isset($_SESSION[$navKey]) && trim((string) $_SESSION[$navKey]) !== "") {
        $navFullName = trim((string) $_SESSION[$navKey]);
        break;
    }
}
$navParts     = preg_split('/[\s_.\-]+/', $navFullName, -1, PREG_SPLIT_NO_EMPTY);
$navFirstName = isset($navParts[0]) ? $navParts[0] : "Profile";
$navIsAdmin   = isset($_SESSION["is_admin"]) && $_SESSION["is_admin"] === true;
$navHome      = $navIsAdmin ? "adminprofile.php" : "profile.php";

/* Notification count for the bell: adoption decisions the user has not seen yet
   + unread messages from the admin (same things profile.php lists under Notifications). Skipped for admins. */
$navNotifyCount = 0;
if (!$navIsAdmin && !empty($_SESSION["email"])) {
    $navEmail = (string) $_SESSION["email"];
    $navDb = null;
    try {
        $navDb = @new mysqli("localhost", "supremo", "", "db_supremo");
        if ($navDb->connect_errno) {
            $navDb = null;
        }
    } catch (Exception $navErr) {
        error_log($navErr->getMessage());
        $navDb = null;
    } catch (Throwable $navErr) {
        error_log($navErr->getMessage());
        $navDb = null;
    }

    if ($navDb) {
        $navQueries = array(
            "SELECT COUNT(*) FROM petadoption_form
             WHERE emailAddress = ? AND requestStatus <> 'Pending' AND userSeen = 0",
            "SELECT COUNT(*) FROM admin_messages
             WHERE recipientEmail = ? AND isRead = 0"
        );
        foreach ($navQueries as $navSql) {
            try {
                $navStmt = $navDb->prepare($navSql);
                if ($navStmt) {
                    $navStmt->bind_param("s", $navEmail);
                    $navStmt->execute();
                    $navCount = 0;
                    $navStmt->bind_result($navCount);
                    $navStmt->fetch();
                    $navNotifyCount += (int) $navCount;
                    $navStmt->close();
                }
            } catch (Exception $navErr) {
                error_log($navErr->getMessage());
            } catch (Throwable $navErr) {
                error_log($navErr->getMessage());
            }
        }
        $navDb->close();
    }
}
$navLink = $navHome . ($navNotifyCount > 0 ? "#notifications" : "");
?>
<style>
.navbar .nav-actions { display: flex !important; align-items: center !important; gap: 15px !important; }

/* Profile button and Donate button share the same size and shape */
.navbar .nav-actions .profile-pill,
.navbar .nav-actions .btn-donate-nav {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 8px;
    box-sizing: border-box !important;
    height: 48px !important;
    min-width: 112px !important;
    margin: 0 !important;
    padding: 0 18px !important;
    border-radius: 30px !important;
    font-family: inherit;
    font-size: 18px !important;
    font-weight: 700 !important;
    line-height: 1.2 !important;
    text-decoration: none !important;
    white-space: nowrap !important;
}

.navbar .nav-actions .profile-pill {
    position: relative !important;
    background: #e8a860 !important;
    color: #fff !important;
    border: none !important;
    box-shadow: none !important;
    transition: background 0.2s ease, transform 0.2s ease;
}

.navbar .nav-actions .profile-pill:hover,
.navbar .nav-actions .profile-pill:focus {
    background: #d48f4d !important;
    transform: scale(1.04);
}

.navbar .nav-actions .profile-pill::before,
.navbar .nav-actions .profile-pill::after {
    content: none !important;
    display: none !important;
}

.navbar .nav-actions .profile-pill svg {
    width: 20px;
    height: 20px;
    flex: 0 0 auto;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.navbar .nav-actions .profile-pill .profile-nav-name {
    max-width: 130px;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Notification bell: always visible for logged-in users, number shows only when there is something new */
.navbar .nav-actions .nav-bell {
    position: relative !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    flex: 0 0 auto !important;
    box-sizing: border-box !important;
    width: 48px !important;
    height: 48px !important;
    margin: 0 !important;
    padding: 0 !important;
    border-radius: 50% !important;
    background: #e8a860 !important;
    color: #fff !important;
    border: none !important;
    box-shadow: none !important;
    text-decoration: none !important;
    transition: background 0.2s ease, transform 0.2s ease;
}

.navbar .nav-actions .nav-bell:hover,
.navbar .nav-actions .nav-bell:focus {
    background: #d48f4d !important;
    transform: scale(1.06);
}

.navbar .nav-actions .nav-bell::before,
.navbar .nav-actions .nav-bell::after {
    content: none !important;
    display: none !important;
}

.navbar .nav-actions .nav-bell svg {
    width: 22px;
    height: 22px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.navbar .nav-actions .nav-bell .nav-notify-badge {
    position: absolute;
    top: -6px;
    right: -6px;
    min-width: 22px;
    height: 22px;
    padding: 0 6px;
    box-sizing: border-box;
    border-radius: 999px;
    background: #e53935;
    color: #fff;
    border: 2px solid #fff;
    font-size: 12px;
    font-weight: 700;
    line-height: 18px;
    text-align: center;
    animation: navNotifyPulse 1.6s ease-in-out infinite;
}

@keyframes navNotifyPulse {
    0%, 100% { transform: scale(1); }
    50%      { transform: scale(1.15); }
}

@media (max-width: 900px) {
    .navbar .nav-actions .profile-pill {
        min-width: 0 !important;
        padding: 0 14px !important;
    }

    .navbar .nav-actions .profile-pill .profile-nav-name {
        display: none;
    }
}
</style>

<?php if (!$navIsAdmin): ?>
<a href="profile.php#notifications" class="nav-bell"
   title="<?php echo $navNotifyCount > 0 ? 'You have ' . $navNotifyCount . ' new notification(s)' : 'Notifications'; ?>"
   aria-label="Notifications">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
    <?php if ($navNotifyCount > 0): ?>
        <span class="nav-notify-badge"><?php echo $navNotifyCount > 99 ? "99+" : $navNotifyCount; ?></span>
    <?php endif; ?>
</a>
<?php endif; ?>

<a href="<?php echo $navHome; ?>" class="profile-pill" title="My Profile">
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <circle cx="12" cy="7" r="4"></circle>
        <path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"></path>
    </svg>
    <span class="profile-nav-name"><?php echo htmlspecialchars($navFirstName, ENT_QUOTES, "UTF-8"); ?></span>
</a>