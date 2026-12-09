<?php
session_start();
require_once dirname(__FILE__) . "/donation_methods.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $firstName = trim(isset($_POST["firstName"]) ? $_POST["firstName"] : "");
    $lastName  = trim(isset($_POST["lastName"]) ? $_POST["lastName"] : "");
    $email     = trim(isset($_POST["emailAddress"]) ? $_POST["emailAddress"] : "");
    $method    = isset($_POST["paymentMethod"]) ? $_POST["paymentMethod"] : "";
    $type      = isset($_POST["donationType"]) ? $_POST["donationType"] : "once";
    $isCustom  = (isset($_POST["isCustom"]) ? $_POST["isCustom"] : "0") === "1";
    $amount    = (float) preg_replace("/[^0-9.]/", "", isset($_POST["amount"]) ? $_POST["amount"] : "");

    $allowedMethods = $DONATION_METHODS;

    if (
        $firstName === "" || $lastName === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !in_array($method, $allowedMethods, true) ||
        $amount <= 0 || $amount > 99999999.99
    ) {
        $_SESSION["donation_error"] = "Please fill in all fields correctly (name, valid email, amount and payment method).";
        header("Location: donate.php?donation=error");
        exit;
    }

    $currency     = "PHP";
    $customAmount = $isCustom ? $amount : null;
    $donationDate = date("Y-m-d");

    try {
        $conn = new mysqli("localhost", "root", "", "db_supremo");
        $conn->set_charset("utf8");

        $stmt = $conn->prepare(
            "INSERT INTO `donateus_pop-up`
            (firstName, lastName, emailAddress, donationAmount, currency, customAmount, paymentMethod, donationDate)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "sssdsdss",
            $firstName, $lastName, $email, $amount, $currency, $customAmount, $method, $donationDate
        );
        $stmt->execute();
        $newId = $conn->insert_id;
        $stmt->close();

        if ($type === "monthly") {
            $upd = $conn->prepare("UPDATE `donateus_pop-up` SET recurringID = ? WHERE `donteus_pop-up_Num` = ?");
            $upd->bind_param("ii", $newId, $newId);
            $upd->execute();
            $upd->close();
        }

        $conn->close();
        header("Location: donate.php?donation=success");
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION["donation_error"] = $e->getMessage();
        header("Location: donate.php?donation=error");
    }
    exit;
}

$status = isset($_GET["donation"]) ? $_GET["donation"] : "";
$errorDetail = isset($_SESSION["donation_error"]) ? $_SESSION["donation_error"] : "";
unset($_SESSION["donation_error"]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="donate-style.css">
    <link rel="stylesheet" href="donatepopup-style.css">
    <style>
        .popup-wrapper { z-index: 9999; }
        .donation-popup { max-height: 92vh; overflow-y: auto; }
        .popup-right { max-height: 92vh; overflow-y: auto; }
        #donationForm { display: flex; flex-direction: column; gap: 10px; width: 100%; }
        #donationForm .input-container { width: 100%; }
        #donationForm select.custom-amount { width: 100%; }
        #donationForm .donate-btn { position: relative; z-index: 10; display: block; width: 100%; cursor: pointer; pointer-events: auto; }
    </style>
    <title>Donate - Supremo Furbabies</title>
    <style>
        /* Navbar buttons - match the home page */
        .navbar .nav-actions { display: flex !important; align-items: center !important; gap: 20px !important; flex-shrink: 0; }
        .navbar .nav-actions .btn-login,
        .navbar .nav-actions .btn-signup,
        .navbar .nav-actions .btn-donate-nav {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            margin: 0 !important;
            font-family: inherit;
            font-size: 1rem !important;
            font-weight: bold !important;
            line-height: normal !important;
            border-radius: 8px !important;
            text-decoration: none !important;
            white-space: nowrap !important;
            color: #fff !important;
            background-color: #e6a765 !important;
            border: 1px solid #e6a765 !important;
            transition: 0.3s ease;
        }
        .navbar .nav-actions .btn-login,
        .navbar .nav-actions .btn-signup { padding: 10px 20px !important; }
        .navbar .nav-actions .btn-donate-nav { padding: 10px 25px !important; margin-left: 8px !important; }
        .navbar .nav-actions .btn-login:hover,
        .navbar .nav-actions .btn-signup:hover,
        .navbar .nav-actions .btn-donate-nav:hover {
            background-color: #d48f4d !important;
            border-color: #d48f4d !important;
            transform: scale(1.05);
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        }
    </style>
</head>

<body>

    <nav class="navbar">
        <div class="logo">
            <a href="home.php">
                <img src="mainlogo/logo.png" alt="Paw Logo">
            </a>
        </div>

        <ul class="nav-links">
            <li>
                <a href="home.php">Home</a>
            </li>

            <li class="dropdown">
                <a href="aboutus.php" class="dropbtn">About Us ▾</a>
                <ul class="dropdown-content">
                    <li><a href="contactus.php">Contact Us</a></li>
                    <li><a href="faqs.php">FAQs</a></li>
                </ul>
            </li>

            <li class="dropdown">
                <a href="ourfurbabies.php" class="dropbtn">Our Furbabies ▾</a>
                <ul class="dropdown-content">
                    <li><a href="ourfurbabies.php#filters">Adopt & Rescues</a></li>
                    <li><a href="donate.php" class="active">Donate</a></li>
                </ul>
            </li>

            <li>
                <a href="getinvolved.php">Get Involved</a>
            </li>

            <li>
                <a href="latest.php">Latest</a>
            </li>
        </ul>

        <div class="nav-actions">
        <?php if (isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true): ?>

            <?php include "nav_profile.php"; ?>

        <?php else: ?>

            <a href="login.php" class="btn btn-login">Log In</a>
            <a href="login.php?view=signup" class="btn btn-signup">Sign Up</a>

        <?php endif; ?>

        <a href="donate.php" class="btn-donate-nav">Donate</a>
        </div>
    </nav>

    <?php if ($status === "success"): ?>
        <div id="donation-alert" style="background:#d4edda;color:#155724;padding:14px;text-align:center;font-weight:bold;">
            Thank you! Your donation has been recorded.
        </div>
    <?php elseif ($status === "error"): ?>
        <div id="donation-alert" style="background:#f8d7da;color:#721c24;padding:14px;text-align:center;font-weight:bold;">
            Sorry, we could not process your donation. Please check your details and try again.
            <?php if ($errorDetail !== ""): ?>
                <br><small><?php echo htmlspecialchars($errorDetail); ?></small>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="hero" id="home">
        <div class="overlay-card">
            <h2>Make a Donation Today!</h2>
            <p class="sub">Be Their Hero: Transform Lives with Your Support</p>
            <p>Supremo Furbabies is dedicated to rescuing,
                rehabilitating, and rehoming stray animals in Thailand.
                With your support, we can:</p>

            <ul>
                <li>Provide medical care to injured and sick animals</li>
                <li>Conduct sterilizations to control the stray population</li>
                <li>Offer shelter and nourishment to those in need</li>
                <li>Educate communities about animal welfare</li>
            </ul>

            <p>Without your help, we would be unable to deliver the results we see
                today. It is because of your support and generosity that we are able
                to improve the standard of animal welfare in our region and reduce
                the number of stray animals born to a life of suffering.</p>

            <p><strong>Every donation goes directly to supporting animals who need our help.</strong></p>

            <button class="btn-donate-nav open-donate" type="button">Donate</button>
        </div>
    </section>

    <section class="donate-kind">
        <h1>DONATE IN KIND...</h1>
        <div class="cards">
            <div class="card orange">
                <h3>Furbabies Wishlists</h3>
                <ul>
                    <li>Dog food (kibble and canned)</li>
                    <li>Cat food (kibble and canned)</li>
                    <li>Crates, carriers or cages</li>
                    <li>Pee pads</li>
                    <li>Scratching posts for the cats</li>
                    <li>Brushes and toys for cats</li>
                    <li>Vaccines, medicine and vitamins</li>
                    <li>Leashes, harnesses and collars</li>
                </ul>
            </div>

            <div class="card orange">
                <h3>Shelter Wishlists</h3>
                <ul>
                    <li>Detergent powder and bleach</li>
                    <li>Dishwashing paste or liquid</li>
                    <li>Garbage bags (XXL)</li>
                    <li>Bath towels</li>
                    <li>Foot rugs or door mats</li>
                    <li>Old newspapers</li>
                    <li>Toilet paper</li>
                    <li>Mops and brooms</li>
                    <li>Clinic supplies (alcohol, cotton, etc.)</li>
                </ul>
            </div>
        </div>
    </section>

    <section class="channels">
        <h1>DONATION CHANNELS</h1>
        <div class="channel-grid">
            <div class="channel">
                <img class="channel-logo-img" src="channels/gcash.png" alt="GCash Logo">
                <span>09166274982<br><strong>Emma T.</strong></span>
            </div>

            <div class="channel">
                <img class="channel-logo-img" src="channels/paymaya.png" alt="PayMaya Logo">
                <span>09455765496<br><strong>Exequiel Raul T.</strong></span>
            </div>

            <div class="channel">
                <img class="channel-logo-img" src="channels/paypal.png" alt="PayPal Logo">
                <span>09455765496<br><strong>Exequiel Raul T.</strong></span>
            </div>

            <div class="channel">
                <img class="channel-logo-img" src="channels/gotyme.png" alt="GoTyme Logo">
                <span>091512866758<br><strong>Jennifer Torres</strong></span>
            </div>
        </div>
    </section>

    <footer class="main-footer">
        <div class="footer-container">
            <div class="footer-brand">
                <h2 class="footer-logo">Supremo <br> Furbabies</h2>
                <div class="social-links">
                    <a href="https://www.facebook.com/profile.php?id=100063836844165"><img src="footer/facebook.png" alt="Facebook"></a>
                    <a href="https://www.instagram.com/gjprias/reels/"><img src="footer/instagram.png" alt="Instagram"></a>
                    <a href="https://www.tiktok.com/@supremo.babies8?is_from_webapp=1&sender_device=pc"><img src="footer/tiktok.png" alt="TikTok"></a>
                </div>
            </div>

            <div class="footer-mailing">
                <h3>Mailing List</h3>
                <p>Join the family and be part of a compassionate effort to give every animal a second chance!</p>
                <div class="email-input-wrapper">
                    <input type="email" placeholder="Email Address" class="footer-input">
                </div>
            </div>

            <div class="footer-links">
                <ul>
                    <li><a href="faqs.php">FAQs</a></li>
                    <li><a href="contactus.php#privacy-section">PRIVACY POLICY</a></li>
                    <li><a href="#" class="terms-open">TERMS & CONDITIONS</a></li>
                    <li><a href="#">SITE MAP</a></li>
                    <li><a href="contactus.php">CONTACT US</a></li>
                </ul>
            </div>
        </div>
    </footer>

    <?php
$donateAction   = "donate.php";
$donateTriggers = ".open-donate, .btn-donate-nav, .btn-donate-main";
include "donate_popup.php";
?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const privacyModal = document.getElementById("privacyModal");
        const termsModal = document.getElementById("termsModal");

        document.querySelectorAll(".open-privacy").forEach(btn => {
            btn.addEventListener("click", (e) => {
                e.preventDefault();
                if (privacyModal) privacyModal.classList.add("active");
            });
        });
        if (privacyModal) {
            privacyModal.addEventListener("click", (e) => {
                if (e.target === privacyModal) privacyModal.classList.remove("active");
            });
        }

        document.querySelectorAll(".terms-open").forEach(btn => {
            btn.addEventListener("click", (e) => {
                e.preventDefault();
                if (termsModal) termsModal.classList.add("active");
            });
        });
        if (termsModal) {
            termsModal.addEventListener("click", (e) => {
                if (e.target === termsModal) termsModal.classList.remove("active");
            });
        }
    });
    </script>

</body>

</html>