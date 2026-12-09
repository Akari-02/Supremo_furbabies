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
        header("Location: aboutus.php?donation=error");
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
        header("Location: aboutus.php?donation=success");
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION["donation_error"] = $e->getMessage();
        header("Location: aboutus.php?donation=error");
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
  <title>About Us - Supremo Furbabies</title>
  <link rel="stylesheet" href="aboutus-style.css">
  <link rel="stylesheet" href="donatepopup-style.css">
  <link rel="stylesheet" href="terms-style.css">
  <style>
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
<link rel="stylesheet" href="footer.css">
</head>
<body class="about-page">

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

  <main>
    <section class="hero" style="background: url('Pictures/aboutushome.png') no-repeat center center; background-size: cover; height: 100vh;">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <h1>KNOW US</h1>
    <p>Every Stray should be Given a Second Chance.</p>
  </div>
</section>


    <section class="about-section">
      <div class="about-container">
        <div class="about-image">
          <img src="Pictures/about.png" alt="Supremo Furbabies team">
        </div>
        <div class="about-copy">
          <p class="section-label">ABOUT US</p>
          <h2>Supremo Furbabies</h2>
          <p>Supremo Furbabies is a cat and dog rescue shelter in Malabon, founded by Jennie Torres in 2021. It began with a few rescued animals and grew during the pandemic as more strays needed help.</p>
          <p>With compassion and dedication, Jennie and her family care for hundreds of rescued cats and dogs. Today, the shelter continues to give stray animals a second chance while promoting responsible pet ownership.</p>
        </div>
      </div>
    </section>

    <section class="impact-section">
      <div class="impact-top">
        <p class="impact-pretitle">Be the Hero they’ve been waiting for...</p>
      </div>
      <div class="impact-stats">
        <article class="impact-stat">
          <p class="stat-number">600+</p>
          <span>SHELTERED</span>
        </article>
        <article class="impact-stat">
          <p class="stat-number">800+</p>
          <span>RESCUED</span>
        </article>
        <article class="impact-stat">
          <p class="stat-number">200+</p>
          <span>SPAYED &amp; NEUTERED</span>
        </article>
        <article class="impact-stat">
          <p class="stat-number">300+</p>
          <span>REHOMED</span>
        </article>
      </div>

      <div class="mission-vision">
        <div class="mission-block">
          <h2>Our Mission</h2>
          <div class="circle-grid">
            <article class="circle-card">
              <img src="Pictures/torescue.png" alt="To rescue">
              <p>To rescue</p>
            </article>
            <article class="circle-card">
              <img src="Pictures/rehab.png" alt="To rehabilitate">
              <p>To rehabilitate</p>
            </article>
            <article class="circle-card">
              <img src="Pictures/rehome.png" alt="To rehome">
              <p>To rehome</p>
            </article>
          </div>
        </div>

        <div class="vision-block">
          <h2>Our Vision</h2>
          <div class="circle-grid">
            <article class="circle-card">
              <img src="Pictures/friend.png" alt="Animal-friendly">
              <p>Animal-friendly communities</p>
            </article>
            <article class="circle-card">
              <img src="Pictures/kind.png" alt="Foster kindness">
              <p>Foster kindness</p>
            </article>
            <article class="circle-card">
              <img src="Pictures/free.png" alt="Freedom of animals">
              <p>Freedom of animals</p>
            </article>
          </div>
        </div>
      </div>
    </section>

   <header>
  <section class="shelter-section">
  <h2>Our Shelters</h2>
  <p class="shelter-subtitle">Providing safe havens and loving care.</p>

  <div class="shelter-container">
    <div class="shelter-card">
      <div class="shelter-img-wrapper">
        <img src="shelter/malabon.jpg" alt="Malabon Shelter">
      </div>
      <div class="shelter-info">
        <h3>Malabon Shelter</h3>
        <p>11 Pacencia Street, Tugatog, Malabon City</p>
        <a href="https://docs.google.com/forms/d/e/1FAIpQLSd8vl5WFuu2behdcE1wQp66Dwp9wLysKJ-6U8TbeSO3aKjC5Q/viewform?usp=publish-editor" class="btn-book">Book a visit</a>
      </div>
    </div>

    <div class="shelter-card">
      <div class="shelter-img-wrapper">
        <img src="shelter/navotas.png" alt="Navotas Shelter">
      </div>
      <div class="shelter-info">
        <h3>Navotas Shelter</h3>
        <p>1195 M. Naval St. Brgy. Daanghari, Navotas City</p>
        <a href="https://docs.google.com/forms/d/e/1FAIpQLSd8vl5WFuu2behdcE1wQp66Dwp9wLysKJ-6U8TbeSO3aKjC5Q/viewform?usp=dialog" class="btn-book">Book a visit</a>
      </div>
    </div>
  </div>
</section> 
</header>

   <header>
    <section class="beoneofus-section">
    <h2>Be One of Us!</h2>
    <p class="beoneofus-subtitle">Whether you choose to Donate, Adopt, be a Member, or Sponsor, you’re giving them the second chance they’ve been waiting for.</p>

    <div class="beoneofus-container">
        <div class="action-card">
            <img src="beoneofus/donatelogo.jpg" alt="Donate Logo" class="action-icon">
            <h3>Donate</h3>
            <p>Help provide food, shelter, and medical care for our rescued animals.</p>
            <a href="donate.php" class="btn-action">Help Us</a>
        </div>

        <div class="action-card">
            <img src="beoneofus/adoptlogo.jpg" alt="Adopt Logo" class="action-icon">
            <h3>Adopt</h3>
            <p>Give a rescued cat or dog a loving and forever home.</p>
            <a href="ourfurbabies.php" class="btn-action">Bring a member</a>
        </div>

        <div class="action-card">
            <img src="beoneofus/sponsorlogo.jpg" alt="Sponsor Logo" class="action-icon">
            <h3>Sponsor</h3>
            <p>Support a rescue animal by helping with their daily needs and care.</p>
            <a href="getinvolved.php#sponsor" class="btn-action">Partner with us</a>
        </div>
    </div>

    <div class="join-banner">
        <h3>Join</h3>
        <p>Want to join us? Let’s connect!</p>
        <a href="getinvolved.php#volunteer" class="btn-action btn-join">Join us</a>
    </div>
</section>
</header>

  </main>

  <footer class="main-footer">
    <div class="footer-container">
      <div class="footer-brand">
        <h2 class="footer-logo">Supremo Furbabies</h2>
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
          <form class="footer-subscribe" action="contactus.php#contact-form" method="get">
<input type="email" name="email" placeholder="Email Address" class="footer-input" required>
<button type="submit" class="footer-submit">Submit</button>
</form>
        </div>
      </div>

      <div class="footer-links">
        <ul>
          <li><a href="faqs.php">FAQs</a></li>
          <li><a href="contactus.php#privacy-section">PRIVACY POLICY</a></li>
          <li><a href="#" class="open-terms">TERMS & CONDITIONS</a></li>
          <li><a href="#">SITE MAP</a></li>
          <li><a href="contactus.php">CONTACT US</a></li>
        </ul>
      </div>
    </div>
  </footer>


  <!-- DONATE POPUP -->
<div class="popup-wrapper" id="donateModal">
    <div class="donation-popup">
        <!-- LEFT SIDE -->
        <div class="popup-left">
            <img src="pop-up/dog-popup.png" alt="Donate Now" class="hero-img">
            <img src="mainlogo/logo.png" class="mini-logo" alt="Logo"> 
            <h2>Make a Difference today!</h2>
            <p>When you donate with Supremo Furbabies, 100% of your donation will go to the shelter and help us provide care for our rescued animals.</p>
        </div>

        <!-- RIGHT SIDE -->
        <div class="popup-right">
            <form action="aboutus.php" method="POST" id="donationForm">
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

<!-- SCRIPTS (only once, at the very bottom) -->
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

    // OPEN
    document.querySelectorAll(".open-donate, .btn-donate-nav, .btn-donate-main").forEach(btn => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();
            modal.classList.add("active");
        });
    });

    // CLOSE — clicking outside
    modal.addEventListener("click", (e) => {
        if (e.target === modal) modal.classList.remove("active");
    });

    // PRESET AMOUNTS
    amountBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            amountBtns.forEach(b => b.classList.remove("active"));
            btn.classList.add("active");
            donationInput.value = "₱ " + Number(btn.getAttribute("data-amount")).toLocaleString();
            isCustom.value = "0";
        });
    });

    // CUSTOM AMOUNT — clicking the input clears preset + value
    donationInput.addEventListener("focus", () => {
        amountBtns.forEach(b => b.classList.remove("active"));
        donationInput.value = "";
    });

    donationInput.addEventListener("input", () => {
        isCustom.value = "1";
    });

    // GIVE ONCE / MONTHLY TOGGLE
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
const termsModal = document.getElementById("termsModal");
const termsCloseBtn = document.getElementById("termsCloseBtn");
const termsAgreeBtn = document.getElementById("termsAgreeBtn");

window.addEventListener("load", () => {
    if (!sessionStorage.getItem("termsAccepted")) {
        termsModal.classList.add("active");
    }
});

document.querySelectorAll(".open-terms").forEach(link => {
    link.addEventListener("click", (e) => {
        e.preventDefault();
        termsModal.classList.add("active");
    });
});

termsCloseBtn.addEventListener("click", () => {
    termsModal.classList.remove("active");
});

termsAgreeBtn.addEventListener("click", () => {
    termsModal.classList.remove("active");
    sessionStorage.setItem("termsAccepted", "true");
});

termsModal.addEventListener("click", (e) => {
    if (e.target === termsModal) {
        termsModal.classList.remove("active");
    }
});
</script>

</body>
</html>