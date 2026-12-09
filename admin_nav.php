<?php
if (!isset($adminActive)) {
    $adminActive = "";
}

$navPage     = basename(isset($_SERVER["SCRIPT_NAME"]) ? $_SERVER["SCRIPT_NAME"] : "");
$navLoggedIn = isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true;

$navAbout  = in_array($navPage, array("admin_aboutus.php", "admin_contact_us.php", "admin_faqs.php"), true);
$navFurry  = in_array($navPage, array("admin_ourfurbabies.php", "admin_donate.php"), true);
$inRecords = in_array($adminActive, array("records", "message", "requests", "donations", "jobs", "sponsors", "volunteers"), true)
          || in_array($navPage, array("admin_accounts.php", "admin_messages.php"), true);

$navFullName = "";
foreach (array("firstname", "first_name", "firstName", "username") as $navKey) {
    if (isset($_SESSION[$navKey]) && trim((string) $_SESSION[$navKey]) !== "") {
        $navFullName = trim((string) $_SESSION[$navKey]);
        break;
    }
}
$navParts     = preg_split('/[\s_.\-]+/', $navFullName, -1, PREG_SPLIT_NO_EMPTY);
$navFirstName = isset($navParts[0]) ? $navParts[0] : "Admin";
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="paw" viewBox="0 0 64 64">
        <ellipse cx="13" cy="28" rx="6.5" ry="8" transform="rotate(-20 13 28)"/>
        <ellipse cx="26" cy="14" rx="7" ry="9" transform="rotate(-8 26 14)"/>
        <ellipse cx="42" cy="14" rx="7" ry="9" transform="rotate(8 42 14)"/>
        <ellipse cx="55" cy="28" rx="6.5" ry="8" transform="rotate(20 55 28)"/>
        <path d="M32 31c-9 0-17 8-17 15 0 6 5 9 10 9 3 0 5-1 7-1s4 1 7 1c5 0 10-3 10-9 0-7-8-15-17-15z"/>
    </symbol>
    <symbol id="paws" viewBox="0 0 90 90">
        <use href="#paw" x="0" y="2" width="50" height="50"/>
        <use href="#paw" x="38" y="38" width="50" height="50"/>
    </symbol>
</svg>

<style>
.navbar .profile-pill {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #e8a860 !important;
    color: #fff !important;
    border: none !important;
    border-radius: 30px !important;
    box-shadow: none !important;
    padding: 12px 26px !important;
    font-family: inherit;
    font-size: 17px;
    font-weight: 700;
    line-height: 1.2;
    text-decoration: none !important;
    white-space: nowrap;
    cursor: pointer;
    transition: background 0.2s ease, transform 0.2s ease;
}

.navbar .profile-pill:hover,
.navbar .profile-pill:focus {
    background: #d48f4d !important;
    color: #fff !important;
    transform: scale(1.04);
}

.navbar .profile-pill::before,
.navbar .profile-pill::after {
    content: none !important;
    display: none !important;
}

.navbar .profile-pill svg {
    width: 22px;
    height: 22px;
    flex: 0 0 auto;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.navbar .profile-pill .profile-nav-name {
    max-width: 130px;
    overflow: hidden;
    text-overflow: ellipsis;
}

@media (max-width: 900px) {
    .navbar .profile-pill {
        padding: 10px 14px !important;
    }

    .navbar .profile-pill .profile-nav-name {
        display: none;
    }
}
</style>

<nav class="navbar">

    <div class="logo">
        <a href="admin_home.php">
            <img src="mainlogo/logo.png" alt="Supremo Furbabies">
        </a>
    </div>

    <ul class="nav-links">

        <li><a href="admin_home.php" class="<?php echo $navPage === "admin_home.php" ? "active" : ""; ?>">Home</a></li>

        <li class="dropdown">
            <a href="admin_aboutus.php" class="dropbtn<?php echo $navAbout ? " active" : ""; ?>">About Us ▾</a>
            <ul class="dropdown-content">
                <li><a href="admin_contact_us.php" class="<?php echo $navPage === "admin_contact_us.php" ? "active" : ""; ?>">Contact Us</a></li>
                <li><a href="admin_faqs.php" class="<?php echo $navPage === "admin_faqs.php" ? "active" : ""; ?>">FAQs</a></li>
            </ul>
        </li>

        <li class="dropdown">
            <a href="admin_ourfurbabies.php" class="dropbtn<?php echo $navFurry ? " active" : ""; ?>">Our Furbabies ▾</a>
            <ul class="dropdown-content">
                <li><a href="admin_ourfurbabies.php#filters" class="<?php echo $navPage === "admin_ourfurbabies.php" ? "active" : ""; ?>">Adopt &amp; Rescues</a></li>
                <li><a href="admin_donate.php" class="<?php echo $navPage === "admin_donate.php" ? "active" : ""; ?>">Donate</a></li>
            </ul>
        </li>

        <li><a href="admin_getinvolved.php" class="<?php echo $navPage === "admin_getinvolved.php" ? "active" : ""; ?>">Get Involved</a></li>

        <li><a href="admin_latest.php" class="<?php echo $navPage === "admin_latest.php" ? "active" : ""; ?>">Latest</a></li>

        <li class="dropdown">
            <a href="admin_accounts.php" class="dropbtn<?php echo $inRecords ? " active" : ""; ?>">Records ▾</a>
            <ul class="dropdown-content">
                <li><a href="admin_messages.php">Message</a></li>
                <li><a href="adminprofile.php?view=requests&amp;filter=pending">Adoption Requests</a></li>
                <li><a href="adminprofile.php?view=donations&amp;filter=all">Donations</a></li>
                <li><a href="adminprofile.php?view=jobs">Job Applications</a></li>
                <li><a href="adminprofile.php?view=sponsors">Sponsors</a></li>
                <li><a href="adminprofile.php?view=volunteers">Volunteers</a></li>
            </ul>
        </li>

    </ul>

    <div class="nav-actions nav-buttons">
        <?php if ($navLoggedIn): ?>
            <a href="adminprofile.php" class="profile-pill" title="Admin Profile">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="7" r="4"></circle>
                    <path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"></path>
                </svg>
                <span class="profile-nav-name"><?php echo htmlspecialchars($navFirstName, ENT_QUOTES, "UTF-8"); ?></span>
            </a>
        <?php else: ?>
            <a href="login.php" class="btn btn-login">Log In</a>
            <a href="login.php?view=signup" class="btn btn-signup">Sign Up</a>
        <?php endif; ?>
    </div>

</nav>