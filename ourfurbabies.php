<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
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
        header("Location: ourfurbabies.php?donation=error");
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
        header("Location: ourfurbabies.php?donation=success");
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION["donation_error"] = $e->getMessage();
        header("Location: ourfurbabies.php?donation=error");
    }
    exit;
}

$pets = array();

try {
    $petDb = new mysqli("localhost", "root", "", "db_supremo");
    $petDb->set_charset("utf8");
    $petRes = $petDb->query("SELECT petName, petCategory, petImage, petInfo, adoptionStatus FROM furbabies ORDER BY furbaby_Num");
    while ($petRow = $petRes->fetch_assoc()) {
        $pets[] = $petRow;
    }
    $petRes->close();
    $petDb->close();
} catch (Exception $e) {
    error_log($e->getMessage());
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
  <title>Our Fur Babies</title>
  <link rel="stylesheet" href="ourfurbabies-style.css">
  <link rel="stylesheet" href="donatepopup-style.css">
  <link rel="stylesheet" href="privacypopup-style.css">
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

  <style>
    .navbar .nav-actions { display: flex !important; align-items: center !important; gap: 20px !important; }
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
    .adoption-page .navbar { background: rgba(0,0,0,0.85); }
  </style>

  <style>
    .adopted-badge { display: inline-block; margin-top: 8px; padding: 3px 14px; border-radius: 999px; background: #d4edda; color: #155724; font-weight: 700; font-size: 0.85rem; }
    .pet-card.is-adopted .pet-image img { filter: grayscale(60%); opacity: 0.8; }
    .pet-card .btn-adopted { border-color: #999; color: #777; background: #eee; cursor: not-allowed; }
    .pet-card .btn-adopted:hover { background: #eee; }
  </style>
<link rel="stylesheet" href="footer.css">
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
    <nav class="navbar">
      <div class="logo">
        <a href="home.php">
          <img src="mainlogo/logo.png" alt="Paw Logo">
        </a>
      </div>
      <ul class="nav-links">
        <li><a href="home.php">Home</a></li>
        <li class="dropdown">
          <a href="aboutus.php" class="dropbtn">About Us ▾</a>
          <ul class="dropdown-content">
            <li><a href="contactus.php">Contact Us</a></li>
            <li><a href="faqs.php">FAQs</a></li>
          </ul>
        </li>
        <li class="dropdown">
          <a href="ourfurbabies.php" class="active">Our Furbabies ▾</a>
          <ul class="dropdown-content">
            <li><a href="ourfurbabies.php#filters" class="active">Adopt & Rescues</a></li>
            <li><a href="donate.php">Donate</a></li>
          </ul>
        </li>
           <li><a href="getinvolved.php">Get Involved</a></li>
    <li><a href="latest.php">Latest</a></li>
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
  </header>

  <main>
    <section class="adoption-hero">
      <div class="adoption-container">
        <div class="adoption-left">
          <h1>Adopt a shelter Cat or Dog</h1>
          <p>
            Our shelter is home to a variety of loving pets, each waiting for the chance to join a caring family. From playful puppies and curious kittens to gentle adult companions, every animal has a unique personality and story to share.
          </p>
          <a href="adoptform.php" class="btn">Apply Now</a>
        </div>

        <div class="adoption-right">
          <div class="adoption-card">
            <h2>Here’s how to apply:</h2>
            <ul>
              <li>Submit the adoption application form</li>
              <li>Attend the Zoom interview</li>
              <li>Meet our shelter animals in person</li>
              <li>Visit your chosen pet to confirm your choice</li>
              <li>Wait for vet clearance and schedule pick up</li>
              <li>Pay adoption fee of ₱500 (cat) / ₱1000 (dog)</li>
              <li>Take your pet home!</li>
            </ul>
            <a href="faqs.php" class="btn btn-secondary">Adoption FAQ</a>
          </div>
        </div>
      </div>

      <div id = "filters" class="filters">
    <a href="#" class="btn btn-pill active" data-filter="all">ALL</a>
    <a href="#" class="btn btn-pill" data-filter="dog">DOGS</a>
    <a href="#" class="btn btn-pill" data-filter="cat">CATS</a>
  </div>
    </section>

    <section class="pet-gallery">
      <div class="pet-grid">
        <?php foreach ($pets as $p): $isAdopted = ($p["adoptionStatus"] === "Adopted"); ?>
        <article class="pet-card <?php echo $isAdopted ? "is-adopted" : ""; ?>" data-category="<?php echo htmlspecialchars(strtolower($p["petCategory"])); ?>">
          <div class="pet-image"><img src="<?php echo htmlspecialchars($p["petImage"]); ?>" alt="<?php echo htmlspecialchars($p["petName"]); ?>"></div>
          <div class="pet-label">
            <h3><?php echo htmlspecialchars($p["petName"]); ?></h3>
            <span><?php echo htmlspecialchars($p["petInfo"]); ?></span>
            <?php if ($isAdopted): ?>
              <span class="adopted-badge">Adopted</span>
            <?php endif; ?>
          </div>
          <?php if ($isAdopted): ?>
            <span class="btn btn-outline btn-adopted">Adopted</span>
          <?php else: ?>
            <a href="adoptform.php?pet=<?php echo urlencode($p["petName"]); ?>" class="btn btn-outline">Adopt</a>
          <?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>

      <div class="rescue-highlight">
        <div class="rescue-panel">
          <div class="rescue-images">
            <div class="rescue-card">
              <img src="Pictures/before.png" alt="Before rescue">
              <p class="rescue-label">BEFORE</p>
            </div>
            <div class="rescue-card">
              <img src="Pictures/after.jpg" alt="After rescue">
              <p class="rescue-label">AFTER</p>
            </div>
          </div>
          <a href="#" class="btn btn-pill see-more" style="color: black;">See more ▾</a>
        </div>
        <div class="rescue-copy">
          <p class="eyebrow">MEET OUR RESCUES!</p>
          <h2>Arcel</h2>
          <p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.</p>
          <a href="donate.php" class="btn">HELP</a>
        </div>
      </div>

      <div class="donate-panel">
        <div class="donation-card">
          <button class="donate-close" aria-label="Close">×</button>
          <p class="donate-title">Be our superhero!</p>
          <p>Make a donation and find out more about our projects, partners, and what your donation can do.</p>
          <a href="donate.php" class="btn btn-outline">DONATE</a>
          <a href="#" class="btn btn-outline btn-secondary">SORRY, I'LL PASS</a>
        </div>
        <div class="donate-hero">
          <h2>Not ready to adopt yet?</h2>
          <p>don't worry we'll appreciate you helping us!</p>
        </div>
      </div>
    </section>
  </main>

  <footer class="main-footer">
    <div class="footer-container">
      <div class="footer-brand">
        <h2 class="footer-logo">Supremo <br> Furbabies</h2>
        <div class="social-links">
          <a href="#"><img src="footer/facebook.png" alt="Facebook"></a>
          <a href="#"><img src="footer/instagram.png" alt="Instagram"></a>
          <a href="#"><img src="footer/tiktok.png" alt="TikTok"></a>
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
          <li><a href="#" class="open-privacy">PRIVACY POLICY</a></li>
          <li><a href="#" class = "terms-open">TERMS & CONDITIONS</a></li>
          <li><a href="#">SITE MAP</a></li>
          <li><a href="contactus.php">CONTACT US</a></li>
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
        nav.style.background = "rgba(0,0,0,0.85)";
        nav.style.boxShadow = "none";
      }
    });
  </script>

<?php
$donateAction   = "ourfurbabies.php";
$donateTriggers = ".open-donate, .btn-donate-nav, .btn-donate-main";
include "donate_popup.php";
?>

<script>document.addEventListener('DOMContentLoaded', () => {
    const filterBtns = document.querySelectorAll(".filters .btn-pill");
    const petCards = document.querySelectorAll(".pet-card");

    filterBtns.forEach(btn => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();
            filterBtns.forEach(b => b.classList.remove("active"));
            btn.classList.add("active");

            const filter = btn.getAttribute("data-filter");

            petCards.forEach(card => {
                if (filter === "all" || card.getAttribute("data-category") === filter) {
                    card.style.display = "flex";
                } else {
                    card.style.display = "none";
                }
            });
        });
    });
});</script>

</body>
</html>