<?php
session_start();

$currentPage = basename($_SERVER["PHP_SELF"]);
function navActive($pages) {
    global $currentPage;
    return in_array($currentPage, (array)$pages) ? " active" : "";
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $firstName = trim(isset($_POST["firstName"]) ? $_POST["firstName"] : "");
    $lastName  = trim(isset($_POST["lastName"]) ? $_POST["lastName"] : "");
    $email     = trim(isset($_POST["emailAddress"]) ? $_POST["emailAddress"] : "");
    $method    = isset($_POST["paymentMethod"]) ? $_POST["paymentMethod"] : "";
    $type      = isset($_POST["donationType"]) ? $_POST["donationType"] : "once";
    $isCustom  = (isset($_POST["isCustom"]) ? $_POST["isCustom"] : "0") === "1";
    $amount    = (float) preg_replace("/[^0-9.]/", "", isset($_POST["amount"]) ? $_POST["amount"] : "");

    $allowedMethods = array("GCash", "Bank");

    if (
        $firstName === "" || $lastName === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !in_array($method, $allowedMethods, true) ||
        $amount <= 0 || $amount > 99999999.99
    ) {
        $_SESSION["donation_error"] = "Please fill in all fields correctly (name, valid email, amount and payment method).";
        header("Location: faqs.php?donation=error");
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
        header("Location: faqs.php?donation=success");
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION["donation_error"] = $e->getMessage();
        header("Location: faqs.php?donation=error");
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

    <link rel="stylesheet" href="faqs-style.css?v=2">
    <link rel="stylesheet" href="donatepopup-style.css">
    <link rel="stylesheet" href="terms-style.css">

    <style>
        .nav-actions .btn-signup { margin-left: 8px !important; }
        .popup-wrapper { z-index: 9999; }
        .donation-popup { max-height: 92vh; overflow-y: auto; }
        .popup-right { max-height: 92vh; overflow-y: auto; }
        #donationForm { display: flex; flex-direction: column; gap: 10px; width: 100%; }
        #donationForm .input-container { width: 100%; }
        #donationForm select.custom-amount { width: 100%; }
        #donationForm .donate-btn { position: relative; z-index: 10; display: block; width: 100%; cursor: pointer; pointer-events: auto; }
        .donation-alert { position: fixed; top: 90px; left: 50%; transform: translateX(-50%); z-index: 10000; padding: 14px 24px; border-radius: 10px; font-weight: bold; text-align: center; max-width: 90%; cursor: pointer; }
        .donation-alert.success { background: #d4edda; color: #155724; }
        .donation-alert.error { background: #f8d7da; color: #721c24; }
    </style>

    <title>FAQ - Supremo Furbabies</title>
<link rel="stylesheet" href="footer.css">
</head>

<body>

<?php if ($status === "success"): ?>
    <div class="donation-alert success" onclick="this.style.display='none'">
        Thank you! Your donation has been recorded.
    </div>
<?php elseif ($status === "error"): ?>
    <div class="donation-alert error" onclick="this.style.display='none'">
        Sorry, we could not process your donation. Please check your details and try again.
        <?php if ($errorDetail !== ""): ?>
            <br><small><?php echo htmlspecialchars($errorDetail); ?></small>
        <?php endif; ?>
    </div>
<?php endif; ?>

<header class="hero">

    <nav class="navbar">
    <div class="logo">
        <a href="home.php">
            <img src="mainlogo/logo.png" alt="Paw Logo">
        </a>
    </div>

    <ul class="nav-links">
        <li><a href="home.php" class="<?php echo trim(navActive('home.php')); ?>">Home</a></li>

        <li class="dropdown">
            <a href="aboutus.php" class="dropbtn<?php echo navActive(array('aboutus.php', 'contactus.php', 'faqs.php')); ?>">About Us ▾</a>
            <ul class="dropdown-content">
                <li><a href="contactus.php">Contact Us</a></li>
                <li><a href="faqs.php">FAQs</a></li>
            </ul>
        </li>

        <li class="dropdown">
            <a href="ourfurbabies.php" class="dropbtn<?php echo navActive(array('ourfurbabies.php', 'donate.php')); ?>">Our Furbabies ▾</a>
            <ul class="dropdown-content">
                <li><a href="ourfurbabies.php#filters">Adopt &amp; Rescues</a></li>
                <li><a href="donate.php">Donate</a></li>
            </ul>
        </li>

        <li><a href="getinvolved.php" class="<?php echo trim(navActive('getinvolved.php')); ?>">Get Involved</a></li>

        <li><a href="latest.php" class="<?php echo trim(navActive('latest.php')); ?>">Latest</a></li>
    </ul>

    <div class="nav-actions">
        <?php if (isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true): ?>
            <?php include "nav_profile.php"; ?>
        <?php else: ?>
            <a href="login.php" class="btn btn-login">Log In</a>
            <a href="login.php?view=signup" class="btn btn-signup">Sign Up</a>
        <?php endif; ?>

        <a href="#" class="btn-donate-nav">Donate</a>
    </div>
</nav>
<script>
window.addEventListener("scroll", function () {
    const nav = document.querySelector(".navbar");
    if (!nav) return;

    if (window.scrollY > 50) {
        nav.style.background = "rgba(0,0,0,0.85)";
        nav.style.boxShadow = "0 4px 12px rgba(0,0,0,0.2)";
    } else {
        nav.style.background = "rgba(0,0,0,0.65)";
        nav.style.boxShadow = "none";
    }
});
</script>

</header>


<!-- FAQ CATEGORIES -->

<section class="faq-section faq-top">

    <h1 class="faq-title">
        Frequently Asked Questions
    </h1>


    <div class="faq-categories">

        <div class="cat-item">
            <img src="faq-paw/paw.png" alt="paw" class="paw-icon">
            <a href="#adoption">
                Adoption and Rehoming
            </a>
        </div>


        <div class="cat-item">
            <img src="faq-paw/paw.png" alt="paw" class="paw-icon">
            <a href="#rescue">
                Animal Rescue
            </a>
        </div>


        <div class="cat-item">
            <img src="faq-paw/paw.png" alt="paw" class="paw-icon">
            <a href="#donating">
                Donating
            </a>
        </div>


        <div class="cat-item">
            <img src="faq-paw/paw.png" alt="paw" class="paw-icon">
            <a href="#spay">
                Spay/Neuter (Kapon)
            </a>
        </div>


        <div class="cat-item">
            <img src="faq-paw/paw.png" alt="paw" class="paw-icon">
            <a href="#volunteering">
                Volunteering
            </a>
        </div>


        <div class="cat-item">
            <img src="faq-paw/paw.png" alt="paw" class="paw-icon">
            <a href="#hired">
                Get Hired
            </a>
        </div>

    </div>

</section>



<!-- FAQ CONTENT -->

<section class="faq-section">

    <div class="content-area">


        <!-- ADOPTION -->

        <div id="adoption" class="faq-category-group">

            <h2>
                Adoption and Rehoming
            </h2>

            <ul class="faq-list">

                <li>
                    <span class="faq-question">
                        What are the requirements to adopt a pet?
                    </span>

                    <p>
                        Simply browse our available pets, click "Adopt Me,"
                        and fill out the application form. Our team will guide
                        you through the next steps.
                    </p>
                </li>


                <li>
                    <span class="faq-question">
                        How can I adopt from Supremo Furbabies?
                    </span>

                    <p>
                        Applicants go through a screening process to ensure
                        that our rescued animals go to loving homes. The
                        process includes an online interview via Zoom and at
                        least two (2) separate shelter visits to meet and get
                        to know your chosen pet.
                        <a href="#">
                            Apply here.
                        </a>
                    </p>
                </li>


                <li>
                    <span class="faq-question">
                        Can you adopt my pet?
                    </span>

                    <p>
                        We do NOT adopt owned pets. We already have 2 shelters
                        for animals rescued from cruelty and neglect that are
                        waiting to be adopted.
                    </p>
                </li>


                <li>
                    <span class="faq-question">
                        Can my adoption get denied?
                    </span>

                    <p>
                        Yes. Some reasons for denied applications include:
                        Not being able to keep their pet indoors,
                        incompatibility with the household, plus other
                        circumstances that may be damaging to the health,
                        safety, and happiness of our shelter animals.
                    </p>
                </li>


                <li>
                    <span class="faq-question">
                        I live in the province/abroad. Can I still adopt?
                    </span>

                    <p>
                        Yes, we welcome applications from individuals living
                        in the province or city. Please contact us for more
                        information on the adoption process.
                    </p>
                </li>


                <li>
                    <span class="faq-question">
                        Can I return my adopted pet if I change my mind?
                    </span>

                    <p>
                        Unfortunately, we cannot accept returns of adopted
                        pets. A pet is a lifetime commitment. However, if you
                        truly can't keep your adopted pet, please don't abandon
                        them on the streets or with strangers. Please return
                        them to us so we can find another home for them.
                    </p>
                </li>

            </ul>

        </div>



        <!-- ANIMAL RESCUE -->

        <div id="rescue" class="faq-category-group">

            <h2>
                Animal Rescue
            </h2>

            <ul class="faq-list">

                <li>

                    <span class="faq-question">
                        Can you treat a homeless victim of hit-and-run?
                    </span>

                    <p>
                        Calling us does not guarantee that the animal will be
                        rescued due to limited space at the shelter and not
                        enough volunteers. Hit-and-run victims need immediate
                        care, and waiting for someone else to respond may cost
                        the animal's life.
                    </p>

                </li>

            </ul>

        </div>



        <!-- DONATING -->

        <div id="donating" class="faq-category-group">

            <h2>
                Donating
            </h2>

            <ul class="faq-list">

                <li>

                    <span class="faq-question">
                        How do I donate?
                    </span>

                    <p>
                        We accept cash donations via bank transfer, Gcash and
                        Paypal. Donations in kind are also accepted and can be
                        delivered to the shelter or ordered from our partner
                        shops. Check out our donation channels here.
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        Can I donate my pet to you?
                    </span>

                    <p>
                        Pets are not donations. A donation is meant to help a
                        charity organization and leaving your pet with us is
                        the opposite of helping.
                    </p>

                </li>

            </ul>

        </div>



        <!-- SPAY / NEUTER -->

        <div id="spay" class="faq-category-group">

            <h2>
                Spay/Neuter (Kapon)
            </h2>

            <ul class="faq-list">

                <li>

                    <span class="faq-question">
                        Do you offer spay/neuter services?
                    </span>

                    <p>
                        No, we do not offer spay/neuter services. Please
                        contact other local veterinary clinics for more
                        information.
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        Are all of your pets spayed?
                    </span>

                    <p>
                        Not yet, some of them have severe conditions that
                        can't undergo the procedure. The shelter also lacks
                        funds, which is why we are seeking your help.
                    </p>

                </li>

            </ul>

        </div>



        <!-- VOLUNTEERING -->

        <div id="volunteering" class="faq-category-group">

            <h2>
                Volunteering
            </h2>

            <ul class="faq-list">

                <li>

                    <span class="faq-question">
                        How can I volunteer for Supremo Furbabies?
                    </span>

                    <p>
                        Volunteer applicants must first attend the volunteer
                        orientation to see what assignments suit them. Please
                        follow our Facebook or Instagram for updates on when
                        the next volunteer orientation is scheduled, or visit
                        this page.
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        Can I volunteer without attending the orientation?
                    </span>

                    <p>
                        Yes, you can do this by participating in our Shelter
                        Feeding, Shelter Cleaning or Project Calm programs.
                        These are volunteer activities that you can organize
                        with your workmates, classmates, family or friends.
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        Is there a time quota for volunteer work?
                    </span>

                    <p>
                        No. Some people volunteer only once a week, once a
                        month, or whenever their schedule allows it. Shelter
                        volunteer work must be within operating hours.
                        (Monday-Saturday except Wednesdays and holidays,
                        between 8am to 5pm)
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        Can I volunteer if I'm under 18?
                    </span>

                    <p>
                        Yes, but volunteers under 18 must be accompanied by a
                        parent or guardian. Volunteers under 15 must be
                        accompanied by an adult at all times while volunteering
                        at the shelter.
                    </p>

                </li>

            </ul>

        </div>



        <!-- GET HIRED -->

        <div id="hired" class="faq-category-group">

            <h2>
                Get Hired
            </h2>

            <ul class="faq-list">

                <li>

                    <span class="faq-question">
                        What are the roles you are offering?
                    </span>

                    <p>
                        We only have workers as drivers and assistants when
                        rescuing the dogs to different areas.
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        Should we own a vehicle in order to apply?
                    </span>

                    <p>
                        Not necessarily. We often rent vans or cars to rescue
                        the dogs and cats.
                    </p>

                </li>


                <li>

                    <span class="faq-question">
                        What are the requirements to apply?
                    </span>

                    <ul>

                        <li>
                            <span class="faq-answer">
                                Resume/Bio-data
                            </span>
                        </li>

                        <li>
                            <span class="faq-answer">
                                Valid government-issued ID
                            </span>
                        </li>

                        <li>
                            <span class="faq-answer">
                                Barangay Clearance / Police Clearance
                            </span>
                        </li>

                        <li>
                            <span class="faq-answer">
                                Driver's License (For driver role)
                            </span>
                        </li>

                        <li>
                            <span class="faq-answer">
                                Medical Certificate
                            </span>
                        </li>

                        <li>
                            <span class="faq-answer">
                                Vaccination Card
                            </span>
                        </li>

                        <li>
                            <span class="faq-answer">
                                Interview and practical assessment/trial rescue shift
                            </span>
                        </li>

                    </ul>

                </li>

            </ul>

        </div>

    </div>

</section>



<!-- DONATE POPUP -->

<div class="popup-wrapper" id="donateModal">

    <div class="donation-popup">

        <div class="popup-left">

            <img src="pop-up/dog-popup.png"
                 alt="Donate Now"
                 class="hero-img">

            <img src="mainlogo/logo.png"
                 class="mini-logo"
                 alt="Logo">

            <h2>
                Make a Difference today!
            </h2>

            <p>
                When you donate with Supremo Furbabies, 100% of your donation
                will go to the shelter and help us provide care for our
                rescued animals.
            </p>

        </div>


        <div class="popup-right">

            <form action="faqs.php" method="POST" id="donationForm">

                <div class="form-header">

                    <img src="pop-up/secure-icon.png"
                         alt="Secure Icon"
                         class="secure-icon">

                    <h3>
                        Secure donation
                    </h3>

                </div>

                <input type="hidden" name="donationType" id="donation-type" value="once">
                <input type="hidden" name="isCustom" id="is-custom" value="0">


                <div class="toggle-group">

                    <button type="button" class="type-btn active" data-type="once">
                        <b>Give once</b>
                    </button>

                    <button type="button" class="type-btn" data-type="monthly">
                        <b>Monthly</b>
                    </button>

                </div>


                <div class="amount-grid">

                    <button type="button" class="amount-btn" data-amount="60000">
                        ₱ 60k
                    </button>

                    <button type="button" class="amount-btn" data-amount="30000">
                        ₱ 30k
                    </button>

                    <button type="button" class="amount-btn" data-amount="10000">
                        ₱ 10k
                    </button>

                    <button type="button" class="amount-btn" data-amount="3000">
                        ₱ 3,000
                    </button>

                    <button type="button" class="amount-btn" data-amount="1500">
                        ₱ 1,500
                    </button>

                    <button type="button" class="amount-btn" data-amount="500">
                        ₱ 500
                    </button>

                </div>


                <div class="input-container">

                    <input type="text"
                           id="donation-input"
                           name="amount"
                           placeholder="PHP"
                           class="custom-amount"
                           required>

                </div>

                <div class="input-container">
                    <input type="text" name="firstName" placeholder="First Name" class="custom-amount" maxlength="100" required>
                </div>

                <div class="input-container">
                    <input type="text" name="lastName" placeholder="Last Name" class="custom-amount" maxlength="100" required>
                </div>

                <div class="input-container">
                    <input type="email" name="emailAddress" placeholder="Email Address" class="custom-amount" maxlength="100" required>
                </div>

                <div class="input-container">
                    <select name="paymentMethod" class="custom-amount" required>
                        <option value="" disabled selected>Payment Method</option>
                        <option value="GCash">GCash</option>
                        <option value="Bank">Bank</option>
                    </select>
                </div>


                <button type="submit" class="donate-btn" id="donate-submit" onclick="return submitDonation(event)">
                    Donate
                </button>

            </form>

        </div>

    </div>

</div>



<!-- DONATE SCRIPT -->

<script>

function submitDonation(e) {
    e.preventDefault();
    var form = document.getElementById("donationForm");
    if (form.reportValidity()) {
        form.submit();
    }
    return false;
}

document.addEventListener("DOMContentLoaded", () => {

    const modal = document.getElementById("donateModal");

    const amountBtns =
        document.querySelectorAll(".amount-btn");

    const donationInput =
        document.getElementById("donation-input");

    const isCustom =
        document.getElementById("is-custom");

    const donationType =
        document.getElementById("donation-type");


    /* OPEN DONATION POPUP */

    document.querySelectorAll(
        ".open-donate, .btn-donate-nav, .btn-donate-main"
    ).forEach(btn => {

        btn.addEventListener("click", (e) => {

            e.preventDefault();

            modal.classList.add("active");

        });

    });


    /* CLOSE WHEN CLICKING OUTSIDE */

    modal.addEventListener("click", (e) => {

        if (e.target === modal) {

            modal.classList.remove("active");

        }

    });


    /* PRESET AMOUNTS */

    amountBtns.forEach(btn => {

        btn.addEventListener("click", () => {

            amountBtns.forEach(b =>
                b.classList.remove("active")
            );

            btn.classList.add("active");

            donationInput.value =
                "₱ " +
                Number(
                    btn.getAttribute("data-amount")
                ).toLocaleString();

            isCustom.value = "0";

        });

    });


    /* CUSTOM AMOUNT */

    donationInput.addEventListener("focus", () => {

        amountBtns.forEach(b =>
            b.classList.remove("active")
        );

        donationInput.value = "";

    });

    donationInput.addEventListener("input", () => {

        isCustom.value = "1";

    });


    /* GIVE ONCE / MONTHLY */

    document.querySelectorAll(".type-btn").forEach(btn => {

        btn.addEventListener("click", () => {

            document.querySelectorAll(".type-btn").forEach(b =>
                b.classList.remove("active")
            );

            btn.classList.add("active");

            donationType.value = btn.getAttribute("data-type");

        });

    });

});

</script>



<!-- FOOTER -->

<footer class="main-footer">

    <div class="footer-container">


        <div class="footer-brand">

            <h2 class="footer-logo">
                Supremo <br> Furbabies
            </h2>

            <div class="social-links">

                <a href="https://www.facebook.com/profile.php?id=100063836844165">
                    <img src="footer/facebook.png" alt="Facebook">
                </a>

                <a href="https://www.instagram.com/gjprias/reels/">
                    <img src="footer/instagram.png" alt="Instagram">
                </a>

                <a href="https://www.tiktok.com/@supremo.babies8?is_from_webapp=1&sender_device=pc">
                    <img src="footer/tiktok.png" alt="TikTok">
                </a>

            </div>

        </div>


        <div class="footer-mailing">

            <h3>
                Mailing List
            </h3>

            <p>
                Join the family and be part of a compassionate effort to
                give every animal a second chance!
            </p>

            <div class="email-input-wrapper">

                <form class="footer-subscribe" action="contactus.php#contact-form" method="get">
<input type="email" name="email" placeholder="Email Address" class="footer-input" required>
<button type="submit" class="footer-submit">Submit</button>
</form>

            </div>

        </div>


        <div class="footer-links">

            <ul>

                <li>
                    <a href="faqs.php">
                        FAQs
                    </a>
                </li>

                <li>
                    <a href="contactus.php#privacy-section">
                        PRIVACY POLICY
                    </a>
                </li>

                <li>
                    <a href="#" class="terms-open">
                        TERMS & CONDITIONS
                    </a>
                </li>

                <li>
                    <a href="#">
                        SITE MAP
                    </a>
                </li>

                <li>
                    <a href="contactus.php">
                        CONTACT US
                    </a>
                </li>

            </ul>

        </div>

    </div>

</footer>



<!-- TERMS & CONDITIONS POPUP -->

<div class="popup-wrapper" id="termsModal">

    <div class="terms-popup">

        <div class="terms-header">

            <h2>
                Terms and Conditions
            </h2>

            <p class="terms-subtitle">
                Supremo Furbabies Website
            </p>

            <button class="terms-close-btn" id="termsCloseBtn">
                ✕
            </button>

        </div>


        <div class="terms-body">

            <p class="terms-intro">
                Welcome to the Supremo Furbabies website. By accessing or
                using this website, users agree to follow and be bound by
                the following Terms and Conditions. Please read them
                carefully before using the website.
            </p>


            <div class="terms-section">

                <h3>1. Acceptance of Terms</h3>

                <p>
                    By using the Supremo Furbabies website, users acknowledge
                    that they have read, understood, and agreed to these Terms
                    and Conditions. If users do not agree with any part of
                    these terms, they should discontinue use of the website
                    immediately.
                </p>

            </div>


            <div class="terms-section">

                <h3>2. Purpose of the Website</h3>

                <p>
                    The Supremo Furbabies website is created to:
                </p>

                <ul>
                    <li>Promote animal rescue and adoption</li>
                    <li>Provide information about rescued dogs and cats</li>
                    <li>Allow users to apply for adoption</li>
                    <li>Encourage volunteering and sponsorship</li>
                    <li>Sell pet-related products through the online shop</li>
                    <li>Share educational blogs and updates</li>
                </ul>

            </div>


            <div class="terms-section">

                <h3>3. User Responsibilities</h3>

                <p>
                    Users agree to:
                </p>

                <ul>
                    <li>Provide accurate and truthful information when filling out forms</li>
                    <li>Use the website only for lawful purposes</li>
                    <li>Avoid posting harmful, abusive, or inappropriate content</li>
                    <li>Respect the rights and safety of animals, staff, and other users</li>
                    <li>Refrain from attempting to damage or hack the website</li>
                </ul>

                <p>
                    Supremo Furbabies reserves the right to restrict access
                    to users who violate these responsibilities.
                </p>

            </div>


            <div class="terms-section">

                <h3>4. Adoption Policy</h3>

                <p>
                    Submitting an adoption application does not guarantee
                    approval. Supremo Furbabies has the right to:
                </p>

                <ul>
                    <li>Review and verify all submitted information</li>
                    <li>Conduct interviews or background checks if necessary</li>
                    <li>Reject applications that do not meet adoption requirements</li>
                    <li>Ensure that rescued animals are placed in safe and responsible homes</li>
                </ul>

                <p>
                    Adopters are expected to provide proper care, shelter,
                    food, and medical attention for adopted animals.
                </p>

            </div>


            <div class="terms-section">

                <h3>5. Donations and Sponsorships</h3>

                <p>
                    All donations and sponsorships made through the website
                    are voluntary and non-refundable unless otherwise stated.
                    Funds collected will be used for:
                </p>

                <ul>
                    <li>Animal rescue operations</li>
                    <li>Veterinary care</li>
                    <li>Shelter maintenance</li>
                    <li>Food and supplies for rescued animals</li>
                </ul>

            </div>


            <div class="terms-section">

                <h3>6. Intellectual Property</h3>

                <p>
                    All content on the website, including logos, text, images,
                    graphics, and designs, is the property of Supremo Furbabies
                    unless otherwise stated. Unauthorized copying, reproduction,
                    or distribution of website content is prohibited.
                </p>

            </div>


            <div class="terms-section">

                <h3>7. Privacy and Data Protection</h3>

                <p>
                    Personal information collected from users will only be
                    used for website-related transactions, applications,
                    communication, and services. Supremo Furbabies will take
                    reasonable measures to protect user information from
                    unauthorized access.
                </p>

            </div>


            <div class="terms-section">

                <h3>8. Limitation of Liability</h3>

                <p>
                    Supremo Furbabies will not be held liable for:
                </p>

                <ul>
                    <li>Temporary website unavailability</li>
                    <li>Technical issues or system interruptions</li>
                    <li>Loss of data caused by unauthorized access</li>
                    <li>Actions of third-party services connected to the website</li>
                </ul>

                <p>
                    Users access and use the website at their own risk.
                </p>

            </div>


            <div class="terms-section">

                <h3>9. Changes to Terms and Conditions</h3>

                <p>
                    Supremo Furbabies reserves the right to modify or update
                    these Terms and Conditions at any time without prior notice.
                    Continued use of the website after changes are posted means
                    users accept the updated terms.
                </p>

            </div>


            <div class="terms-section">

                <h3>10. Contact Information</h3>

                <p>
                    For questions or concerns regarding these Terms and
                    Conditions, users may contact:
                </p>

                <p>
                    <strong>Supremo Furbabies</strong><br>
                    Email: <a href="mailto:supremo.furbabies@gmail.com">
                        supremo.furbabies@gmail.com
                    </a><br>
                    Phone: +63 XXX XXX XXXX
                </p>

            </div>


            <div class="terms-agree-box">

                <p>
                    By using this website, users confirm that they agree to
                    comply with these Terms and Conditions.
                </p>

                <button class="btn-terms-agree" id="termsAgreeBtn">
                    I Understand
                </button>

            </div>

        </div>

    </div>

</div>



<!-- TERMS SCRIPT -->

<script>

const termsModal =
    document.getElementById("termsModal");


/* OPEN TERMS */

document.querySelectorAll(".terms-open").forEach(link => {

    link.addEventListener("click", (e) => {

        e.preventDefault();

        termsModal.classList.add("active");

    });

});


/* CLOSE TERMS */

document.getElementById("termsCloseBtn")
    .addEventListener("click", () => {

        termsModal.classList.remove("active");

    });


/* I UNDERSTAND */

document.getElementById("termsAgreeBtn")
    .addEventListener("click", () => {

        termsModal.classList.remove("active");

    });


/* CLOSE WHEN CLICKING OUTSIDE */

termsModal.addEventListener("click", (e) => {

    if (e.target === termsModal) {

        termsModal.classList.remove("active");

    }

});

</script>

</body>
</html>