<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

$servername = "localhost";
$username   = "supremo";
$password   = "";
$dbname     = "db_supremo";

$conn = mysqli_connect($servername, $username, $password, $dbname);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8");

$errors = array();
$old    = array("name" => "", "phone" => "", "email" => "", "message" => "");

if (isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true) {
    if (!empty($_SESSION["fullname"])) {
        $old["name"] = trim((string) $_SESSION["fullname"]);
    }
    if (!empty($_SESSION["email"])) {
        $old["email"] = trim((string) $_SESSION["email"]);
    }
}
if (isset($_GET["email"]) && filter_var(trim($_GET["email"]), FILTER_VALIDATE_EMAIL)) {
    $old["email"] = trim($_GET["email"]);
}

$success = false;
if (isset($_SESSION["contact_success"])) {
    $success = true;
    unset($_SESSION["contact_success"]);
}

$status = isset($_GET["donation"]) ? $_GET["donation"] : "";
$errorDetail = isset($_SESSION["donation_error"]) ? $_SESSION["donation_error"] : "";
unset($_SESSION["donation_error"]);

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["donationType"])) {
    $firstName = trim(isset($_POST["firstName"]) ? $_POST["firstName"] : "");
    $lastName  = trim(isset($_POST["lastName"]) ? $_POST["lastName"] : "");
    $email     = trim(isset($_POST["emailAddress"]) ? $_POST["emailAddress"] : "");
    $method    = isset($_POST["paymentMethod"]) ? $_POST["paymentMethod"] : "";
    $type      = $_POST["donationType"];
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
        header("Location: admin_contact_us.php?donation=error");
        exit;
    }

    $currency     = "PHP";
    $customAmount = $isCustom ? $amount : null;
    $donationDate = date("Y-m-d");

    $sql  = "INSERT INTO `donateus_pop-up`
             (firstName, lastName, emailAddress, donationAmount, currency, customAmount, paymentMethod, donationDate)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        $_SESSION["donation_error"] = mysqli_error($conn);
        header("Location: admin_contact_us.php?donation=error");
        exit;
    }

    mysqli_stmt_bind_param(
        $stmt,
        "sssdsdss",
        $firstName, $lastName, $email, $amount, $currency, $customAmount, $method, $donationDate
    );

    if (!mysqli_stmt_execute($stmt)) {
        $_SESSION["donation_error"] = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        header("Location: admin_contact_us.php?donation=error");
        exit;
    }

    $newId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if ($type === "monthly" && $newId > 0) {
        $upd = mysqli_prepare($conn, "UPDATE `donateus_pop-up` SET recurringID = ? WHERE `donteus_pop-up_Num` = ?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, "ii", $newId, $newId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }
    }

    header("Location: admin_contact_us.php?donation=success");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $old["name"]    = isset($_POST["name"])    ? trim($_POST["name"])    : "";
    $old["phone"]   = isset($_POST["phone"])   ? trim($_POST["phone"])   : "";
    $old["email"]   = isset($_POST["email"])   ? trim($_POST["email"])   : "";
    $old["message"] = isset($_POST["message"]) ? trim($_POST["message"]) : "";

    if ($old["name"] === "" || strlen($old["name"]) > 100) {
        $errors[] = "Please enter your name (max 100 characters).";
    }
    if (!preg_match('/^\+?[0-9][0-9 \-]{6,18}$/', $old["phone"])) {
        $errors[] = "Please enter a valid phone number.";
    }
    if (!filter_var($old["email"], FILTER_VALIDATE_EMAIL) || strlen($old["email"]) > 100) {
        $errors[] = "Please enter a valid email address.";
    }
    if ($old["message"] === "" || strlen($old["message"]) > 500) {
        $errors[] = "Please enter a message (max 500 characters).";
    }

    if (empty($errors)) {
        $sql  = "INSERT INTO contactus (fullName, phoneNumber, emailAddress, contactUsMessage)
                 VALUES (?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssss",
                $old["name"], $old["phone"], $old["email"], $old["message"]);

            $saved = false;
            try {
                $saved = mysqli_stmt_execute($stmt);
            } catch (mysqli_sql_exception $e) {
                error_log($e->getMessage());
            }

            if ($saved) {
                mysqli_stmt_close($stmt);
                $_SESSION["contact_success"] = true;
                header("Location: admin_contact_us.php#contact-form");
                exit;
            } else {
                $errors[] = "Sorry, we couldn't save your message. Please try again.";
            }
            mysqli_stmt_close($stmt);
        } else {
            $errors[] = "Sorry, something went wrong. Please try again later.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Contact Us</title>
  <link rel="stylesheet" href="admin_contactus_style.css">
  <link rel = "stylesheet" href = "admin_donate_pop-up_style.css">
  <link rel="stylesheet" href="admin_terms.css">
  <link rel="stylesheet" href="admin_privacy_pop-up_style.css">
  <link rel="stylesheet" href="admin_footer.css">
  <style>
    .form-alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-size: 15px; }
    .form-alert.success { background: #e6f6ea; color: #1e6b34; border: 1px solid #b7e1c1; }
    .form-alert.error   { background: #fdecec; color: #9b1c1c; border: 1px solid #f3bcbc; }
    .form-alert ul { margin: 0; padding-left: 18px; }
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
<body class="adoption-page">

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

  <header class="page-header">
    <?php include "admin_nav.php"; ?>
</header>
<section class="contact-section">
    <div class="contact-container">
     
      <div class="contact-details">
        <div class="contact-item">
          <img src="icons/telephone.png" alt="Phone Icon">
          <a href="tel:0000000000">0000000000</a>
        </div>
        <div class="contact-item">
          <img src="icons/mail.png" alt="Email Icon">
          <a href="mailto:supremofurbabies@gmail.com">supremofurbabies@gmail.com</a>
        </div>
        <div class="contact-item">
          <img src="icons/location.png" alt="Location Icon">
          <p>11 Pacencia St., Tugatog, Malabon City<br>
             1195 M. Naval St. Brgy. Daanghari, Navotas City</p>
        </div>
      </div>

      <div class="contact-form" id="contact-form">

        <?php if ($success): ?>
          <div class="form-alert success">Thank you! Your message has been sent.</div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="form-alert error">
            <ul>
              <?php foreach ($errors as $err): ?>
                <li><?php echo htmlspecialchars($err); ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form action="admin_contact_us.php#contact-form" method="post">
          <label for="name">Your Name *</label>
          <input type="text" id="name" name="name" placeholder="First" maxlength="100"
                 value="<?php echo htmlspecialchars($old['name']); ?>" required>

          <label for="phone">Phone Number *</label>
          <input type="tel" id="phone" name="phone" placeholder="+63 000 000 0000" maxlength="20"
                 value="<?php echo htmlspecialchars($old['phone']); ?>" required>

          <label for="email">Email Address *</label>
          <input type="email" id="email" name="email" placeholder="example@example.com" maxlength="100"
                 value="<?php echo htmlspecialchars($old['email']); ?>" required>

          <label for="message">Your Message *</label>
          <textarea id="message" name="message" placeholder="Input Message" maxlength="500" required><?php echo htmlspecialchars($old['message']); ?></textarea>

          <button type="submit" class="btn-send">Send</button>
        </form>
      </div>
    </div>
  </section>

  <section id = "privacy-section" class="privacy-section">
    <div class="privacy-container">
      <h2>PRIVACY POLICIES</h2>
      <p>
        We collect personal information such as your name, contact details, and housing information 
        to evaluate adoption applications and ensure animal welfare. Your information is kept 
        confidential and will not be sold, rented, or shared with third parties for marketing purposes.
      </p>
      <p>
        Details may be shared with licensed veterinarians or microchip registries when necessary 
        for animal care or registration. By submitting an application, you consent to the use of 
        your data for the adoption process, which may include background or reference checks.
      </p>
      <p>
        We maintain industry‑standard security measures to protect your data from unauthorized 
        access or disclosure.
      </p>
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
          <li><a href="#" class = "terms-open">TERMS & CONDITIONS</a></li>
          <li><a href="#">SITE MAP</a></li>
          <li><a href="admin_contact_us.php">CONTACT US</a></li>
        </ul>
      </div>
    </div>
  </footer>

  <script>
    window.addEventListener("scroll", function(){
      const nav = document.querySelector(".navbar");
      if(window.scrollY > 50){
        nav.style.background = "rgba(0,0,0,0.85)";
        nav.style.boxShadow = "0 4px 12px rgba(0,0,0,0.2)";
      } else{
        nav.style.background = "rgba(0,0,0,0.65)";
        nav.style.boxShadow = "none";
      }
    });
  </script>

<div class="popup-wrapper" id="donateModal">
    <div class="donation-popup">
        <div class="popup-left">
            <img src="pop-up/dog-popup.png" alt="Donate Now" class="hero-img">
            <img src="mainlogo/logo.png" class="mini-logo" alt="Logo"> 
            <h2>Make a Difference today!</h2>
            <p>When you donate with Supremo Furbabies, 100% of your donation will go to the shelter and help us provide care for our rescued animals.</p>
        </div>

        <div class="popup-right">
            <form action="admin_contact_us.php" method="POST" id="donationForm">
                <div class="form-header">
                    <img src="pop-up/secure-icon.png" alt="Secure Icon" class="secure-icon">
                    <h3>Secure donation</h3>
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

<script>document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById("donateModal");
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
});</script>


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
<?php
mysqli_close($conn);
?>