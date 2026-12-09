<?php
session_start();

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
        header("Location: admin_donate.php?donation=error");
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
        header("Location: admin_donate.php?donation=success");
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION["donation_error"] = $e->getMessage();
        header("Location: admin_donate.php?donation=error");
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
    <link rel="stylesheet" href="admin_donate_style.css">
    <link rel="stylesheet" href="admin_donate_pop-up_style.css">
    <link rel="stylesheet" href="admin_terms.css">
    <link rel="stylesheet" href="admin_privacy_pop-up_style.css">
    <link rel="stylesheet" href="admin_footer.css">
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

    <?php include "admin_nav.php"; ?>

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
                    <a href="https://www.facebook.com/adminprofile.php?id=100063836844165"><img src="footer/facebook.png" alt="Facebook"></a>
                    <a href="https://www.instagram.com/gjprias/reels/"><img src="footer/instagram.png" alt="Instagram"></a>
                    <a href="https://www.tiktok.com/@supremo.babies8?is_from_webapp=1&sender_device=pc"><img src="footer/tiktok.png" alt="TikTok"></a>
                </div>
            </div>

            <div class="footer-mailing">
                <h3>Mailing List</h3>
                <p>Join the family and be part of a compassionate effort to give every animal a second chance!</p>
                <div class="email-input-wrapper">
                    <form class="footer-subscribe" action="admin_contact_us.php#contact-form" method="get">
                        <input type="email" name="email" placeholder="Email Address" class="footer-input" required>
                        <button type="submit" class="footer-submit">Submit</button>
                    </form>
                </div>
            </div>

            <div class="footer-links">
                <ul>
                    <li><a href="admin_faqs.php">FAQs</a></li>
                    <li><a href="admin_contact_us.php#privacy-section">PRIVACY POLICY</a></li>
                    <li><a href="#" class="terms-open">TERMS & CONDITIONS</a></li>
                    <li><a href="#">SITE MAP</a></li>
                    <li><a href="admin_contact_us.php">CONTACT US</a></li>
                </ul>
            </div>
        </div>
    </footer>

    <div class="popup-wrapper" id="donateModal">
        <div class="donation-popup">
            <div class="popup-left">
                <img src="pop-up/dog-popup.png" alt="Donate Now" class="hero-img">
                <img src="mainlogo/logo.png" class="mini-logo" alt="Logo">
                <h2 style="color: black;">Make a Difference today!</h2>
                <p style="color: black;">When you donate with Supremo Furbabies, 100% of your donation will go to the shelter and help us provide care for our rescued animals.</p>
            </div>

            <div class="popup-right">
                <form action="admin_donate.php" method="POST" id="donationForm">
                    <div class="form-header">
                        <img src="pop-up/secure-icon.png" alt="Secure Icon" class="secure-icon">
                        <h3 style="color: black;">Secure donation</h3>
                    </div>

                    <input type="hidden" name="donationType" id="donation-type" value="once">
                    <input type="hidden" name="isCustom" id="is-custom" value="0">

                    <div class="toggle-group">
                        <button type="button" class="type-btn active" data-type="once"><b>Give once</b></button>
                        <button type="button" class="type-btn" data-type="monthly"><b>Monthly</b></button>
                    </div>

                    <div class="amount-grid">
                        <button type="button" class="amount-btn" data-amount="60000">₱ 60k</button>
                        <button type="button" class="amount-btn" data-amount="30000">₱ 30k</button>
                        <button type="button" class="amount-btn" data-amount="10000">₱ 10k</button>
                        <button type="button" class="amount-btn" data-amount="3000">₱ 3,000</button>
                        <button type="button" class="amount-btn" data-amount="1500">₱ 1,500</button>
                        <button type="button" class="amount-btn" data-amount="500">₱ 500</button>
                    </div>

                    <div class="input-container">
                        <input type="text" id="donation-input" name="amount" placeholder="PHP" class="custom-amount" required>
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

                    <button type="submit" class="donate-btn" id="donate-submit" onclick="return submitDonation(event)">Donate</button>
                </form>
            </div>
        </div>
    </div>

    <script>
    function submitDonation(e) {
        e.preventDefault();
        var form = document.getElementById("donationForm");
        if (form.reportValidity()) {
            form.submit();
        }
        return false;
    }
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.getElementById("donateModal");
        const privacyModal = document.getElementById("privacyModal");
        const termsModal = document.getElementById("termsModal");
        const amountBtns = document.querySelectorAll(".amount-btn");
        const donationInput = document.getElementById("donation-input");
        const isCustom = document.getElementById("is-custom");
        const donationType = document.getElementById("donation-type");

        document.querySelectorAll(".open-donate, .btn-donate-nav, .btn-donate-main").forEach(btn => {
            btn.addEventListener("click", (e) => {
                e.preventDefault();
                modal.classList.add("active");
            });
        });

        modal.addEventListener("click", (e) => {
            if (e.target === modal) modal.classList.remove("active");
        });

        amountBtns.forEach(btn => {
            btn.addEventListener("click", () => {
                amountBtns.forEach(b => b.classList.remove("active"));
                btn.classList.add("active");
                donationInput.value = "₱ " + Number(btn.getAttribute("data-amount")).toLocaleString();
                isCustom.value = "0";
            });
        });

        donationInput.addEventListener("focus", () => {
            amountBtns.forEach(b => b.classList.remove("active"));
            donationInput.value = "";
        });

        donationInput.addEventListener("input", () => {
            isCustom.value = "1";
        });

        document.querySelectorAll(".type-btn").forEach(btn => {
            btn.addEventListener("click", () => {
                document.querySelectorAll(".type-btn").forEach(b => b.classList.remove("active"));
                btn.classList.add("active");
                donationType.value = btn.getAttribute("data-type");
            });
        });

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


<div class="popup-wrapper" id="termsModal">
    <div class="terms-popup">
        <div class="terms-header">
            <h2>Terms and Conditions</h2>
            <p class="terms-subtitle">Supremo Furbabies Website</p>
            <button class="terms-close-btn" id="termsCloseBtn">✕</button>
        </div>

        <div class="terms-body">
            <p class="terms-intro">Welcome to the Supremo Furbabies website. By accessing or using this website, users agree to follow and be bound by the following Terms and Conditions. Please read them carefully before using the website.</p>

            <div class="terms-section">
                <h3>1. Acceptance of Terms</h3>
                <p>By using the Supremo Furbabies website, users acknowledge that they have read, understood, and agreed to these Terms and Conditions. If users do not agree with any part of these terms, they should discontinue use of the website immediately.</p>
            </div>

            <div class="terms-section">
                <h3>2. Purpose of the Website</h3>
                <p>The Supremo Furbabies website is created to:</p>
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
                <p>Users agree to:</p>
                <ul>
                    <li>Provide accurate and truthful information when filling out forms</li>
                    <li>Use the website only for lawful purposes</li>
                    <li>Avoid posting harmful, abusive, or inappropriate content</li>
                    <li>Respect the rights and safety of animals, staff, and other users</li>
                    <li>Refrain from attempting to damage or hack the website</li>
                </ul>
                <p>Supremo Furbabies reserves the right to restrict access to users who violate these responsibilities.</p>
            </div>

            <div class="terms-section">
                <h3>4. Adoption Policy</h3>
                <p>Submitting an adoption application does not guarantee approval. Supremo Furbabies has the right to:</p>
                <ul>
                    <li>Review and verify all submitted information</li>
                    <li>Conduct interviews or background checks if necessary</li>
                    <li>Reject applications that do not meet adoption requirements</li>
                    <li>Ensure that rescued animals are placed in safe and responsible homes</li>
                </ul>
                <p>Adopters are expected to provide proper care, shelter, food, and medical attention for adopted animals.</p>
            </div>

            <div class="terms-section">
                <h3>5. Donations and Sponsorships</h3>
                <p>All donations and sponsorships made through the website are voluntary and non-refundable unless otherwise stated. Funds collected will be used for:</p>
                <ul>
                    <li>Animal rescue operations</li>
                    <li>Veterinary care</li>
                    <li>Shelter maintenance</li>
                    <li>Food and supplies for rescued animals</li>
                </ul>
            </div>

            <div class="terms-section">
                <h3>6. Intellectual Property</h3>
                <p>All content on the website, including logos, text, images, graphics, and designs, is the property of Supremo Furbabies unless otherwise stated. Unauthorized copying, reproduction, or distribution of website content is prohibited.</p>
            </div>

            <div class="terms-section">
                <h3>7. Privacy and Data Protection</h3>
                <p>Personal information collected from users will only be used for website-related transactions, applications, communication, and services. Supremo Furbabies will take reasonable measures to protect user information from unauthorized access.</p>
            </div>

            <div class="terms-section">
                <h3>8. Limitation of Liability</h3>
                <p>Supremo Furbabies will not be held liable for:</p>
                <ul>
                    <li>Temporary website unavailability</li>
                    <li>Technical issues or system interruptions</li>
                    <li>Loss of data caused by unauthorized access</li>
                    <li>Actions of third-party services connected to the website</li>
                </ul>
                <p>Users access and use the website at their own risk.</p>
            </div>

            <div class="terms-section">
                <h3>9. Changes to Terms and Conditions</h3>
                <p>Supremo Furbabies reserves the right to modify or update these Terms and Conditions at any time without prior notice. Continued use of the website after changes are posted means users accept the updated terms.</p>
            </div>

            <div class="terms-section">
                <h3>10. Contact Information</h3>
                <p>For questions or concerns regarding these Terms and Conditions, users may contact:</p>
                <p><strong>Supremo Furbabies</strong><br>
                Email: <a href="mailto:supremo.furbabies@gmail.com">supremo.furbabies@gmail.com</a><br>
                Phone: +63 XXX XXX XXXX</p>
            </div>

            <div class="terms-agree-box">
                <p>By using this website, users confirm that they agree to comply with these Terms and Conditions.</p>
                <button class="btn-terms-agree" id="termsAgreeBtn">I Understand</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var termsModal = document.getElementById("termsModal");
    var termsCloseBtn = document.getElementById("termsCloseBtn");
    var termsAgreeBtn = document.getElementById("termsAgreeBtn");
    if (!termsModal) { return; }

    document.querySelectorAll(".open-terms, .terms-open").forEach(function (link) {
        link.addEventListener("click", function (e) {
            e.preventDefault();
            termsModal.classList.add("active");
        });
    });

    if (termsCloseBtn) {
        termsCloseBtn.addEventListener("click", function () {
            termsModal.classList.remove("active");
        });
    }

    if (termsAgreeBtn) {
        termsAgreeBtn.addEventListener("click", function () {
            termsModal.classList.remove("active");
        });
    }

    termsModal.addEventListener("click", function (e) {
        if (e.target === termsModal) {
            termsModal.classList.remove("active");
        }
    });
})();
</script>

</body>

</html>