<?php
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

function pick($value, $allowed) {
    foreach ($allowed as $a) {
        if (strcasecmp($a, $value) === 0) {
            return $a;
        }
    }
    return false;
}

function chk($current, $val) {
    return strcasecmp($current, $val) === 0 ? " checked" : "";
}

function chkIn($list, $val) {
    foreach ($list as $x) {
        if (strcasecmp($x, $val) === 0) {
            return " checked";
        }
    }
    return "";
}

$statusOpts    = array("Single", "Married", "others");
$sourceOpts    = array("Friends", "Website", "Social Media", "others");
$yesNo         = array("Yes", "No");
$animalOpts    = array("Cat", "Dog", "Both", "Not Decided");
$householdOpts = array("Living Alone", "Spouse", "Parents", "Children Above 18", "Children Below 18", "Relatives", "Room Mate(s)");

$errors = array();
$old = array(
    "pet" => "", "first" => "", "last" => "", "phone" => "", "email" => "",
    "residence" => "", "occupation" => "", "birth" => "", "company" => "", "social" => "",
    "status" => "", "previous" => "", "animal" => "", "specific" => "",
    "ideal" => "", "move" => "", "allergies" => ""
);
$oldPrompt = array();
$oldHousehold = array();

if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_GET["pet"]) && is_string($_GET["pet"])) {
    $old["pet"] = substr(trim($_GET["pet"]), 0, 20);
}

$success = false;
if (isset($_SESSION["adoption_success"])) {
    $success = true;
    unset($_SESSION["adoption_success"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    foreach ($old as $key => $value) {
        $old[$key] = (isset($_POST[$key]) && is_string($_POST[$key])) ? trim($_POST[$key]) : "";
    }
    if (isset($_POST["prompt"]) && is_array($_POST["prompt"])) {
        foreach ($_POST["prompt"] as $v) {
            if (is_string($v)) { $oldPrompt[] = $v; }
        }
    }
    if (isset($_POST["household"]) && is_array($_POST["household"])) {
        foreach ($_POST["household"] as $v) {
            if (is_string($v)) { $oldHousehold[] = $v; }
        }
    }

    $phone = preg_replace('/[\s\-]/', '', $old["phone"]);

    if ($old["pet"] === "" || strlen($old["pet"]) > 20) {
        $errors[] = "Please enter the name of the pet you want to adopt (max 20 characters).";
    }
    if ($old["first"] === "" || $old["last"] === "" || strlen($old["first"]) > 100 || strlen($old["last"]) > 100) {
        $errors[] = "Please enter your first and last name.";
    }
    if (!preg_match('/^[0-9]{11}$/', $phone)) {
        $errors[] = "Please enter an 11-digit phone number (e.g. 09123456789).";
    }
    if (!filter_var($old["email"], FILTER_VALIDATE_EMAIL) || strlen($old["email"]) > 100) {
        $errors[] = "Please enter a valid email address.";
    }
    if ($old["residence"] === "" || strlen($old["residence"]) > 500) {
        $errors[] = "Please enter your type of residence (max 500 characters).";
    }
    if (strlen($old["occupation"]) > 500) {
        $errors[] = "Occupation must be 500 characters or less.";
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $old["birth"], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        $errors[] = "Please enter a valid birth date.";
    } elseif ($old["birth"] > date("Y-m-d", strtotime("-18 years"))) {
        $errors[] = "You must be at least 18 years old to adopt.";
    }

    if ($old["company"] === "" || strlen($old["company"]) > 500) {
        $errors[] = "Please enter your company/business name (max 500 characters).";
    }
    if (!filter_var($old["social"], FILTER_VALIDATE_URL) || strlen($old["social"]) > 255) {
        $errors[] = "Please enter a valid social media link (max 255 characters).";
    }

    $statusVal = pick($old["status"], $statusOpts);
    if ($statusVal === false) {
        $errors[] = "Please select your status.";
    }

    $promptVals = array();
    foreach ($oldPrompt as $v) {
        $c = pick($v, $sourceOpts);
        if ($c !== false && !in_array($c, $promptVals)) { $promptVals[] = $c; }
    }
    if (empty($promptVals)) {
        $errors[] = "Please tell us what prompted you to adopt from Supremo Furbabies.";
    }

    $previousVal = pick($old["previous"], $yesNo);
    if ($previousVal === false) {
        $errors[] = "Please tell us if you have adopted from Supremo Furbabies before.";
    }

    $animalVal = pick($old["animal"], $animalOpts);
    if ($animalVal === false) {
        $errors[] = "Please choose what you are looking to adopt.";
    }

    $specificVal = pick($old["specific"], $yesNo);
    if ($specificVal === false) {
        $errors[] = "Please tell us if you are applying to adopt a specific shelter animal.";
    }

    if ($old["ideal"] === "" || strlen($old["ideal"]) > 5000) {
        $errors[] = "Please describe your ideal pet (max 5000 characters).";
    }
    if ($old["move"] === "" || strlen($old["move"]) > 5000) {
        $errors[] = "Please tell us what will happen to your pet if you move (max 5000 characters).";
    }

    $householdVals = array();
    foreach ($oldHousehold as $v) {
        $c = pick($v, $householdOpts);
        if ($c !== false && !in_array($c, $householdVals)) { $householdVals[] = $c; }
    }
    if (empty($householdVals)) {
        $errors[] = "Please select who lives in your household.";
    }

    $allergyVal = pick($old["allergies"], $yesNo);
    if ($allergyVal === false) {
        $errors[] = "Please tell us if any household member is allergic to animals.";
    }

    if (empty($errors)) {
        $occupation = $old["occupation"] === "" ? null : $old["occupation"];
        $prompts    = implode(",", $promptVals);
        $household  = implode(",", $householdVals);

        $sql = "INSERT INTO petadoption_form
                (petToAdopt, firstName, lastName, phoneNumber, emailAddress, residence, occupation, birthDate,
                 businessName, socialMedia, status, adoptSupremo, historyPets, petType, shelterAnimal,
                 petDescription, houseMoving, whyAdopt, allergy)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "sssssssssssssssssss",
                $old["pet"], $old["first"], $old["last"], $phone, $old["email"],
                $old["residence"], $occupation, $old["birth"], $old["company"], $old["social"],
                $statusVal, $prompts, $previousVal, $animalVal, $specificVal,
                $old["ideal"], $old["move"], $household, $allergyVal);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION["adoption_success"] = true;
                header("Location: admin_adoptionform.php#adoption-form");
                exit;
            } else {
                $errors[] = "Sorry, we couldn't save your application. Please try again.";
            }
            mysqli_stmt_close($stmt);
        } else {
            $errors[] = "Sorry, something went wrong. Please try again later.";
        }
    }
}

$showTerms = !$success && empty($errors);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin - Adoption Form</title>
  <link rel="stylesheet" href="admin_adoptionform_style.css">
  <link rel="stylesheet" href="admin_donate_pop-up_style.css">
  <link rel="stylesheet" href="admin_terms.css">
  <link rel="stylesheet" href="admin_privacy_pop-up_style.css">
  <link rel="stylesheet" href="admin_footer.css">
  <style>
    .form-alert { padding: 12px 16px; border-radius: 6px; margin: 0 0 16px; font-size: 15px; text-align: left; }
    .form-alert.success { background: #e6f6ea; color: #1e6b34; border: 1px solid #b7e1c1; }
    .form-alert.error   { background: #fdecec; color: #9b1c1c; border: 1px solid #f3bcbc; }
    .form-alert ul { margin: 0; padding-left: 18px; }
  </style>
</head>
<body class="adoption-page">

  <div class="popup-wrapper" id="termsModal">
    <div class="terms-popup">
        <div class="terms-header">
            <h2>Terms and Conditions for Adoption</h2>
            <p class="terms-subtitle">Supremo Furbabies Website</p>
            <button type="button" class="terms-close-btn" id="termsCloseBtn">&#10005;</button>
        </div>

        <div class="terms-body">
            <p class="terms-intro">Please read the following terms carefully before submitting your adoption application.</p>

            <div class="terms-section">
                <h3>Adoption Terms</h3>
                <ul>
                    <li>You must be at least 18 years old to adopt.</li>
                    <li>All adoptions are subject to approval.</li>
                    <li>You agree to provide a safe, loving environment.</li>
                    <li>Adoption fees must be paid in full before release.</li>
                    <li>You agree to provide proper food, shelter, medical care, and companionship for the adopted pet.</li>
                    <li>You must comply with local laws and regulations regarding pet ownership.</li>
                    <li>You agree not to sell, abandon, or mistreat the adopted pet.</li>
                    <li>You may not use the website for unlawful purposes or to distribute harmful content.</li>
                    <li>We reserve the right to suspend or terminate accounts that violate these terms.</li>
                    <li>Personal information collected during the adoption process will be used solely for adoption-related purposes.</li>
                    <li>We will not share your information with third parties without your consent, except as required by law.</li>
                    <li>Supremo Furbabies is not liable for any damages, injuries, or losses resulting from pet ownership.</li>
                    <li>We make no guarantees regarding the health, behavior, or lifespan of adopted pets.</li>
                    <li>We reserve the right to update or modify these terms at any time.</li>
                    <li>Continued use of the website after changes constitutes acceptance of the revised terms.</li>
                </ul>
            </div>

            <div class="terms-agree-box">
                <p>By continuing, you confirm that you agree to comply with these Terms and Conditions.</p>
                <button type="button" class="btn-terms-agree" id="termsAgreeBtn">I Understand</button>
            </div>
        </div>
    </div>
  </div>

  <header class="page-header">
    <?php include "admin_nav.php"; ?>
  </header>

 <section class="adoption-form-section">
    <div class="form-container" id="adoption-form">
      <h2>Pet Adoption Registration Form</h2>

      <?php if ($success): ?>
        <div class="form-alert success">Thank you! Your adoption application has been submitted.</div>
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

      <form action="admin_adoptionform.php#adoption-form" method="post" class="adoption-form">

        <label for="pet-name">Name of the pet you want to adopt *</label>
        <input type="text" id="pet-name" name="pet" maxlength="20"
               value="<?php echo htmlspecialchars($old['pet']); ?>" required>

        <label for="first-name">Your First Name *</label>
        <input type="text" id="first-name" name="first" placeholder="First" maxlength="100"
               value="<?php echo htmlspecialchars($old['first']); ?>" required>

        <label for="last-name">Your Last Name *</label>
        <input type="text" id="last-name" name="last" placeholder="Last" maxlength="100"
               value="<?php echo htmlspecialchars($old['last']); ?>" required>

        <label for="phone">Phone number *</label>
        <input type="tel" id="phone" name="phone" placeholder="09## ### ####" maxlength="20"
               value="<?php echo htmlspecialchars($old['phone']); ?>" required>

        <label for="email">Email Address *</label>
        <input type="email" id="email" name="email" placeholder="abcd123@gmail.com" maxlength="100"
               value="<?php echo htmlspecialchars($old['email']); ?>" required>

        <label for="residence">Type of Residence *</label>
        <input type="text" id="residence" name="residence" placeholder="House, Apartment, etc." maxlength="500"
               value="<?php echo htmlspecialchars($old['residence']); ?>" required>

        <label for="occupation">Occupation</label>
        <input type="text" id="occupation" name="occupation" maxlength="500"
               value="<?php echo htmlspecialchars($old['occupation']); ?>">

        <label for="birth-date">Birth Date *</label>
        <input type="date" id="birth-date" name="birth"
               value="<?php echo htmlspecialchars($old['birth']); ?>" required>

      <label for="company">Company/Business Name *</label>
      <input type="text" id="company" name="company" placeholder="Type N/A if unemployed" maxlength="500"
             value="<?php echo htmlspecialchars($old['company']); ?>" required>

      <label for="social">Social Media Link *</label>
      <input type="url" id="social" name="social" placeholder="Enter FB/Twitter/X link" maxlength="255"
             value="<?php echo htmlspecialchars($old['social']); ?>" required>

      <label>Status *</label>
      <div class="radio-group">
        <label><input type="radio" name="status" value="Single" required<?php echo chk($old['status'], 'Single'); ?>> Single</label>
        <label><input type="radio" name="status" value="Married"<?php echo chk($old['status'], 'Married'); ?>> Married</label>
        <label><input type="radio" name="status" value="Others"<?php echo chk($old['status'], 'Others'); ?>> Others</label>
      </div>

      <label>What prompted you to adopt from Supremo Furbabies? *</label>
      <div class="checkbox-group">
        <label><input type="checkbox" name="prompt[]" value="Friends"<?php echo chkIn($oldPrompt, 'Friends'); ?>> Friends</label>
        <label><input type="checkbox" name="prompt[]" value="Website"<?php echo chkIn($oldPrompt, 'Website'); ?>> Website</label>
        <label><input type="checkbox" name="prompt[]" value="Social Media"<?php echo chkIn($oldPrompt, 'Social Media'); ?>> Social Media</label>
        <label><input type="checkbox" name="prompt[]" value="Others"<?php echo chkIn($oldPrompt, 'Others'); ?>> Others</label>
      </div>

      <label>Have you adopted from Supremo Furbabies before? *</label>
      <div class="radio-group">
        <label><input type="radio" name="previous" value="Yes" required<?php echo chk($old['previous'], 'Yes'); ?>> Yes</label>
        <label><input type="radio" name="previous" value="No"<?php echo chk($old['previous'], 'No'); ?>> No</label>
      </div>

      <label>What are you looking to adopt? *</label>
      <div class="radio-group">
        <label><input type="radio" name="animal" value="Cat" required<?php echo chk($old['animal'], 'Cat'); ?>> Cat</label>
        <label><input type="radio" name="animal" value="Dog"<?php echo chk($old['animal'], 'Dog'); ?>> Dog</label>
        <label><input type="radio" name="animal" value="Both"<?php echo chk($old['animal'], 'Both'); ?>> Both</label>
        <label><input type="radio" name="animal" value="Not Decided"<?php echo chk($old['animal'], 'Not Decided'); ?>> Not Decided</label>
      </div>

      <label>Are you applying to adopt a specific shelter animal? *</label>
      <div class="radio-group">
        <label><input type="radio" name="specific" value="Yes" required<?php echo chk($old['specific'], 'Yes'); ?>> Yes</label>
        <label><input type="radio" name="specific" value="No"<?php echo chk($old['specific'], 'No'); ?>> No</label>
      </div>

      <label for="ideal-pet">Describe your ideal pet, including its sex, age, appearance, temperament, etc. *</label>
      <textarea id="ideal-pet" name="ideal" rows="6" cols="60" maxlength="5000" required><?php echo htmlspecialchars($old['ideal']); ?></textarea>

      <label for="move-pet">What will happen to your pet if you move? *</label>
      <textarea id="move-pet" name="move" rows="6" cols="60" maxlength="5000" required><?php echo htmlspecialchars($old['move']); ?></textarea>

      <label>Who lives in your household? *</label>
      <div class="checkbox-group">
        <label><input type="checkbox" name="household[]" value="Living Alone"<?php echo chkIn($oldHousehold, 'Living Alone'); ?>> Living Alone</label>
        <label><input type="checkbox" name="household[]" value="Spouse"<?php echo chkIn($oldHousehold, 'Spouse'); ?>> Spouse</label>
        <label><input type="checkbox" name="household[]" value="Parents"<?php echo chkIn($oldHousehold, 'Parents'); ?>> Parents</label>
        <label><input type="checkbox" name="household[]" value="Children Above 18"<?php echo chkIn($oldHousehold, 'Children Above 18'); ?>> Children Over 18</label>
        <label><input type="checkbox" name="household[]" value="Children Below 18"<?php echo chkIn($oldHousehold, 'Children Below 18'); ?>> Children Below 18</label>
        <label><input type="checkbox" name="household[]" value="Relatives"<?php echo chkIn($oldHousehold, 'Relatives'); ?>> Relatives</label>
        <label><input type="checkbox" name="household[]" value="Room Mate(s)"<?php echo chkIn($oldHousehold, 'Room Mate(s)'); ?>> Roommate(s)</label>
      </div>

      <label>Are any members of your household allergic to animals? *</label>
      <div class="radio-group">
        <label><input type="radio" name="allergies" value="Yes" required<?php echo chk($old['allergies'], 'Yes'); ?>> Yes</label>
        <label><input type="radio" name="allergies" value="No"<?php echo chk($old['allergies'], 'No'); ?>> No</label>
      </div>

        <button type="submit" class="btn-submit">Submit Application</button>
      </form>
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
          <li><a href="#" class="terms-open">TERMS &amp; CONDITIONS</a></li>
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

    const termsModal = document.getElementById("termsModal");
    const termsCloseBtn = document.getElementById("termsCloseBtn");
    const termsAgreeBtn = document.getElementById("termsAgreeBtn");

    window.addEventListener("load", function () {
      if (<?php echo $showTerms ? 'true' : 'false'; ?>) {
        termsModal.classList.add("active");
      }
    });

    document.querySelectorAll(".terms-open").forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();
        termsModal.classList.add("active");
      });
    });

    termsCloseBtn.addEventListener("click", function () {
      termsModal.classList.remove("active");
    });

    termsAgreeBtn.addEventListener("click", function () {
      termsModal.classList.remove("active");
    });

    termsModal.addEventListener("click", function (e) {
      if (e.target === termsModal) {
        termsModal.classList.remove("active");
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
            <div class="form-header">
                <img src="pop-up/secure-icon.png" alt="Secure Icon" class="secure-icon">
                <h3>Secure donation</h3>
            </div>

            <div class="toggle-group">
                <button type="button" class="type-btn active"><b>Give once</b></button>
                <button type="button" class="type-btn"><b>Monthly</b></button>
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
                <input type="text" id="donation-input" placeholder="PHP" class="custom-amount">
            </div>
            <button class="donate-btn">Donate</button>
        </div>
    </div>
</div>

<script>document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById("donateModal");
    const amountBtns = document.querySelectorAll(".amount-btn");
    const donationInput = document.getElementById("donation-input");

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
        });
    });

    donationInput.addEventListener("focus", () => {
        amountBtns.forEach(b => b.classList.remove("active"));
        donationInput.value = "";
    });

    document.querySelectorAll(".type-btn").forEach(btn => {
        btn.addEventListener("click", () => {
            document.querySelectorAll(".type-btn").forEach(b => b.classList.remove("active"));
            btn.classList.add("active");
        });
    });
});</script>

</body>
</html>
<?php
mysqli_close($conn);
?>