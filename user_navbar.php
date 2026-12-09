<?php
$navPage     = basename(isset($_SERVER["SCRIPT_NAME"]) ? $_SERVER["SCRIPT_NAME"] : "");
$navLoggedIn = isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true;
$navIsAdmin  = isset($_SESSION["is_admin"]) && $_SESSION["is_admin"] === true;

$navAbout = in_array($navPage, array("aboutus.php", "contactus.php", "faqs.php"), true);
$navFurry = in_array($navPage, array("ourfurbabies.php", "donate.php", "adoptform.php"), true);

$navFullName = "";
foreach (array("firstname", "first_name", "firstName", "username") as $navKey) {
    if (isset($_SESSION[$navKey]) && trim((string) $_SESSION[$navKey]) !== "") {
        $navFullName = trim((string) $_SESSION[$navKey]);
        break;
    }
}
$navParts     = preg_split('/[\s_.\-]+/', $navFullName, -1, PREG_SPLIT_NO_EMPTY);
$navFirstName = isset($navParts[0]) ? $navParts[0] : "Profile";
?>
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
    box-sizing: border-box;
    height: 48px;
    min-width: 112px;
    padding: 0 18px !important;
    font-family: inherit;
    font-size: 18px;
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
    width: 20px;
    height: 20px;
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
        min-width: 0;
        padding: 0 14px !important;
    }

    .navbar .profile-pill .profile-nav-name {
        display: none;
    }
}
</style>

<nav class="navbar">

    <div class="logo">
        <a href="home.php">
            <img src="mainlogo/logo.png" alt="Supremo Furbabies">
        </a>
    </div>

    <button class="hamburger" id="hamburgerBtn" aria-label="Menu">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <ul class="nav-links" id="navLinks">

        <li><a href="home.php" class="<?php echo $navPage === "home.php" ? "active" : ""; ?>">Home</a></li>

        <li class="dropdown">
            <a href="aboutus.php" class="dropbtn<?php echo $navAbout ? " active" : ""; ?>">About Us ▾</a>
            <ul class="dropdown-content">
                <li><a href="contactus.php">Contact Us</a></li>
                <li><a href="faqs.php">FAQs</a></li>
            </ul>
        </li>

        <li class="dropdown">
            <a href="ourfurbabies.php" class="dropbtn<?php echo $navFurry ? " active" : ""; ?>">Our Furbabies ▾</a>
            <ul class="dropdown-content">
                <li><a href="ourfurbabies.php#filters">Adopt &amp; Rescues</a></li>
                <li><a href="donate.php">Donate</a></li>
            </ul>
        </li>

        <li><a href="getinvolved.php" class="<?php echo $navPage === "getinvolved.php" ? "active" : ""; ?>">Get Involved</a></li>

        <li><a href="latest.php" class="<?php echo $navPage === "latest.php" ? "active" : ""; ?>">Latest</a></li>

    </ul>

    <div class="nav-actions">

        <?php if ($navLoggedIn): ?>
            <a href="<?php echo $navIsAdmin ? "adminprofile.php" : "profile.php"; ?>" class="profile-pill" title="My Profile">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="7" r="4"></circle>
                    <path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"></path>
                </svg>
                <span class="profile-nav-name"><?php echo htmlspecialchars($navFirstName, ENT_QUOTES, "UTF-8"); ?></span>
            </a>
        <?php elseif ($navPage === "login.php"): ?>
            <button class="btn-login" onclick="showView('login')">Log In</button>
            <button class="btn-signup" onclick="showView('signup')">Sign Up</button>
        <?php else: ?>
            <a href="login.php" class="btn-login">Log In</a>
            <a href="login.php?view=signup" class="btn-signup">Sign Up</a>
        <?php endif; ?>

        <a href="donate.php" class="btn-donate-nav">Donate</a>

    </div>

</nav>

<script>
document.getElementById("hamburgerBtn").addEventListener("click", function () {
    document.getElementById("navLinks").classList.toggle("open");
});
</script>