<?php
session_start();

$currentPage = basename($_SERVER["PHP_SELF"]);
function navActive($pages) {
    global $currentPage;
    return in_array($currentPage, (array)$pages) ? " active" : "";
}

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
$old = array(
    "first" => "", "last" => "", "email" => "", "phone" => "", "why" => "",
    "experience" => "", "position" => "", "schedule" => "", "previous" => ""
);

$success = false;
if (isset($_SESSION["job_success"])) {
    $success = true;
    unset($_SESSION["job_success"]);
}

$sponsorSuccess = false;
if (isset($_SESSION["sponsor_success"])) {
    $sponsorSuccess = true;
    unset($_SESSION["sponsor_success"]);
}

$volunteerSuccess = false;
if (isset($_SESSION["volunteer_success"])) {
    $volunteerSuccess = true;
    unset($_SESSION["volunteer_success"]);
}

$volunteerErrors = array();
$vOld = array(
    "first" => "", "last" => "", "email" => "", "phone" => "", "why" => "",
    "availability" => "", "task" => "", "experience" => "", "emergency" => ""
);

$sponsorErrors = array();
$sOld = array(
    "first" => "", "last" => "", "email" => "", "phone" => "", "why" => "",
    "amount" => "1000", "method" => "", "rescue" => "", "company" => ""
);

$status = isset($_GET["donation"]) ? $_GET["donation"] : "";
$errorDetail = isset($_SESSION["donation_error"]) ? $_SESSION["donation_error"] : "";
unset($_SESSION["donation_error"]);

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["donationType"])) {
    $dFirstName = trim(isset($_POST["firstName"]) ? $_POST["firstName"] : "");
    $dLastName  = trim(isset($_POST["lastName"]) ? $_POST["lastName"] : "");
    $dEmail     = trim(isset($_POST["emailAddress"]) ? $_POST["emailAddress"] : "");
    $dMethod    = isset($_POST["paymentMethod"]) ? $_POST["paymentMethod"] : "";
    $dType      = $_POST["donationType"];
    $dIsCustom  = (isset($_POST["isCustom"]) ? $_POST["isCustom"] : "0") === "1";
    $dAmount    = (float) preg_replace("/[^0-9.]/", "", isset($_POST["amount"]) ? $_POST["amount"] : "");

    $allowedMethods = array("GCash", "Bank");

    if (
        $dFirstName === "" || $dLastName === "" ||
        !filter_var($dEmail, FILTER_VALIDATE_EMAIL) ||
        !in_array($dMethod, $allowedMethods, true) ||
        $dAmount <= 0 || $dAmount > 99999999.99
    ) {
        $_SESSION["donation_error"] = "Please fill in all fields correctly (name, valid email, amount and payment method).";
        header("Location: getinvolved.php?donation=error");
        exit;
    }

    $dCurrency     = "PHP";
    $dCustomAmount = $dIsCustom ? $dAmount : null;
    $dDonationDate = date("Y-m-d");

    $sql  = "INSERT INTO `donateus_pop-up`
             (firstName, lastName, emailAddress, donationAmount, currency, customAmount, paymentMethod, donationDate)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        $_SESSION["donation_error"] = mysqli_error($conn);
        header("Location: getinvolved.php?donation=error");
        exit;
    }

    mysqli_stmt_bind_param(
        $stmt,
        "sssdsdss",
        $dFirstName, $dLastName, $dEmail, $dAmount, $dCurrency, $dCustomAmount, $dMethod, $dDonationDate
    );

    if (!mysqli_stmt_execute($stmt)) {
        $_SESSION["donation_error"] = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        header("Location: getinvolved.php?donation=error");
        exit;
    }

    $newId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if ($dType === "monthly" && $newId > 0) {
        $upd = mysqli_prepare($conn, "UPDATE `donateus_pop-up` SET recurringID = ? WHERE `donteus_pop-up_Num` = ?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, "ii", $newId, $newId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }
    }

    header("Location: getinvolved.php?donation=success");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["form_type"]) && $_POST["form_type"] === "hire") {

    foreach ($old as $key => $value) {
        $old[$key] = isset($_POST[$key]) ? trim($_POST[$key]) : "";
    }

    $phone = preg_replace('/[\s\-]/', '', $old["phone"]);
    $fullName = $old["first"] . " " . $old["last"];

    if ($old["first"] === "" || $old["last"] === "" || strlen($fullName) > 100) {
        $errors[] = "Please enter your first and last name (max 100 characters combined).";
    }
    if (!filter_var($old["email"], FILTER_VALIDATE_EMAIL) || strlen($old["email"]) > 100) {
        $errors[] = "Please enter a valid email address.";
    }
    if (!preg_match('/^[0-9]{11}$/', $phone)) {
        $errors[] = "Please enter an 11-digit contact number (e.g. 09123456789).";
    }
    if ($old["why"] === "" || strlen($old["why"]) > 5000) {
        $errors[] = "Please tell us why you want to join (max 5000 characters).";
    }
    if ($old["experience"] === "" || strlen($old["experience"]) > 1000) {
        $errors[] = "Please enter your relevant experience (max 1000 characters).";
    }
    if ($old["position"] === "" || strlen($old["position"]) > 100) {
        $errors[] = "Please enter your preferred position (max 100 characters).";
    }
    if (strlen($old["schedule"]) > 100) {
        $errors[] = "Work schedule must be 100 characters or less.";
    }
    if (strlen($old["previous"]) > 1000) {
        $errors[] = "Previous work experience must be 1000 characters or less.";
    }

    if (empty($errors)) {
        $schedule = $old["schedule"] === "" ? null : $old["schedule"];
        $previous = $old["previous"] === "" ? null : $old["previous"];

        $sql = "INSERT INTO jobapplication
                (fullName, firstName, lastName, emailAddress, phoneNumber, whyJoin, relevantExperiece, prefferedPosition, workSchedule, previousWorkExperience)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssssssssss",
                $fullName, $old["first"], $old["last"], $old["email"], $phone,
                $old["why"], $old["experience"], $old["position"], $schedule, $previous);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION["job_success"] = true;
                header("Location: getinvolved.php#qualifications");
                exit;
            } else {
                if (mysqli_stmt_errno($stmt) == 1062) {
                    $errors[] = "An application with this email and contact number has already been submitted.";
                } else {
                    $errors[] = "Sorry, we couldn't save your application. Please try again.";
                }
            }
            mysqli_stmt_close($stmt);
        } else {
            $errors[] = "Sorry, something went wrong. Please try again later.";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["form_type"]) && $_POST["form_type"] === "sponsor") {

    foreach ($sOld as $key => $value) {
        $sOld[$key] = isset($_POST[$key]) ? trim($_POST[$key]) : "";
    }

    $sPhone = preg_replace('/[\s\-]/', '', $sOld["phone"]);
    $sFullName = $sOld["first"] . " " . $sOld["last"];

    if ($sOld["first"] === "" || $sOld["last"] === "" || strlen($sFullName) > 100) {
        $sponsorErrors[] = "Please enter your first and last name (max 100 characters combined).";
    }
    if (!filter_var($sOld["email"], FILTER_VALIDATE_EMAIL) || strlen($sOld["email"]) > 100) {
        $sponsorErrors[] = "Please enter a valid email address.";
    }
    if (!preg_match('/^[0-9]{11}$/', $sPhone)) {
        $sponsorErrors[] = "Please enter an 11-digit contact number (e.g. 09123456789).";
    }
    if ($sOld["why"] === "" || strlen($sOld["why"]) > 5000) {
        $sponsorErrors[] = "Please tell us why you want to join (max 5000 characters).";
    }
    if (!preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/', $sOld["amount"]) || (float)$sOld["amount"] < 1000) {
        $sponsorErrors[] = "Monthly sponsorship must be at least 1,000 pesos.";
    }
    if ($sOld["method"] === "" || strlen($sOld["method"]) > 100) {
        $sponsorErrors[] = "Please enter your donation method (max 100 characters).";
    }
    if (strlen($sOld["rescue"]) > 100) {
        $sponsorErrors[] = "Preferred rescue must be 100 characters or less.";
    }
    if (strlen($sOld["company"]) > 100) {
        $sponsorErrors[] = "Company name must be 100 characters or less.";
    }

    if (empty($sponsorErrors)) {
        $sRescue  = $sOld["rescue"] === "" ? null : $sOld["rescue"];
        $sCompany = $sOld["company"] === "" ? null : $sOld["company"];

        $sql = "INSERT INTO sponsorregistration
                (fullName, firstName, lastName, emailAddress, phoneNumber, whyJoin, monthlySponsorship, donationMethod, prefferedRescue, companyName)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssssssssss",
                $sFullName, $sOld["first"], $sOld["last"], $sOld["email"], $sPhone,
                $sOld["why"], $sOld["amount"], $sOld["method"], $sRescue, $sCompany);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION["sponsor_success"] = true;
                header("Location: getinvolved.php#qualifications");
                exit;
            } else {
                if (mysqli_stmt_errno($stmt) == 1062) {
                    $sponsorErrors[] = "A sponsor registration with this email and contact number already exists.";
                } else {
                    $sponsorErrors[] = "Sorry, we couldn't save your registration. Please try again.";
                }
            }
            mysqli_stmt_close($stmt);
        } else {
            $sponsorErrors[] = "Sorry, something went wrong. Please try again later.";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["form_type"]) && $_POST["form_type"] === "volunteer") {

    foreach ($vOld as $key => $value) {
        $vOld[$key] = isset($_POST[$key]) ? trim($_POST[$key]) : "";
    }

    $vPhone = preg_replace('/[\s\-]/', '', $vOld["phone"]);
    $vEmergency = preg_replace('/[\s\-]/', '', $vOld["emergency"]);
    $vFullName = $vOld["first"] . " " . $vOld["last"];

    if ($vOld["first"] === "" || $vOld["last"] === "" || strlen($vFullName) > 100) {
        $volunteerErrors[] = "Please enter your first and last name (max 100 characters combined).";
    }
    if (!filter_var($vOld["email"], FILTER_VALIDATE_EMAIL) || strlen($vOld["email"]) > 100) {
        $volunteerErrors[] = "Please enter a valid email address.";
    }
    if (!preg_match('/^[0-9]{11}$/', $vPhone)) {
        $volunteerErrors[] = "Please enter an 11-digit contact number (e.g. 09123456789).";
    }
    if ($vOld["why"] === "" || strlen($vOld["why"]) > 5000) {
        $volunteerErrors[] = "Please tell us why you want to join (max 5000 characters).";
    }
    if ($vOld["availability"] === "" || strlen($vOld["availability"]) > 100) {
        $volunteerErrors[] = "Please enter your availability (max 100 characters).";
    }
    if ($vOld["task"] === "" || strlen($vOld["task"]) > 100) {
        $volunteerErrors[] = "Please enter your preferred tasks (max 100 characters).";
    }
    if (strlen($vOld["experience"]) > 1000) {
        $volunteerErrors[] = "Experience with animals must be 1000 characters or less.";
    }
    if (!preg_match('/^[0-9]{11}$/', $vEmergency)) {
        $volunteerErrors[] = "Please enter an 11-digit emergency contact number (e.g. 09123456789).";
    }

    if (empty($volunteerErrors)) {
        $vExperience = $vOld["experience"] === "" ? null : $vOld["experience"];

        $sql = "INSERT INTO volunteerregistration
                (fullName, firstName, lastName, emailAddress, phoneNumber, whyJoin, availability, prefferedTask, ExperienceWithAnimals, emergencyContact)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssssssssss",
                $vFullName, $vOld["first"], $vOld["last"], $vOld["email"], $vPhone,
                $vOld["why"], $vOld["availability"], $vOld["task"], $vExperience, $vEmergency);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION["volunteer_success"] = true;
                header("Location: getinvolved.php#qualifications");
                exit;
            } else {
                if (mysqli_stmt_errno($stmt) == 1062) {
                    $volunteerErrors[] = "A volunteer registration with this email, contact number and emergency contact already exists.";
                } else {
                    $volunteerErrors[] = "Sorry, we couldn't save your registration. Please try again.";
                }
            }
            mysqli_stmt_close($stmt);
        } else {
            $volunteerErrors[] = "Sorry, something went wrong. Please try again later.";
        }
    }
}

$reopenHire = !empty($errors);
$reopenSponsor = !empty($sponsorErrors);
$reopenVolunteer = !empty($volunteerErrors);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="getinvolved-style.css?v=3">
    <link rel="stylesheet" href="donatepopup-style.css">
    <link rel="stylesheet" href="terms-style.css">

    <style>
        .nav-actions .btn-signup { margin-left: 8px !important; }
        .form-alert { padding: 12px 16px; border-radius: 6px; margin: 0 0 16px; font-size: 15px; text-align: left; }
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

    <title>Get Involved - Supremo Furbabies</title>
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

<div class="hero-bg">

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

    <div class="hero-content">

        <h1>Be Part of Their Second Chance!</h1>

        <p>
            Support, volunteer, or work with us!
            <br><br>
            Be the reason they get the love and care they have been waiting for.
        </p>

    </div>

</header>

    <section class="roles-section-wrapper">

        <div class="roles-overview">

            <div class="role-line">
                <h3>Volunteer</h3>
                <p>Give your time and effort by helping care for rescues, assisting in events, and supporting daily shelter work.</p>
            </div>

            <div class="role-line">
                <h3>Sponsor</h3>
                <p>Provide financial support to help cover food, medical care, and shelter needs.</p>
            </div>

            <div class="role-line">
                <h3>Get Hired</h3>
                <p>Join our team and make a long-term impact in animal care and operations.</p>
            </div>
        </div>
    </section>

</div><!-- /.hero-bg -->


   <section id="qualifications" class="qualifications-policies-section">

    <?php if ($success): ?>
        <div class="form-alert success">Thank you! Your job application has been submitted.</div>
    <?php endif; ?>

    <?php if ($sponsorSuccess): ?>
        <div class="form-alert success">Thank you! Your sponsor registration has been submitted.</div>
    <?php endif; ?>

    <?php if ($volunteerSuccess): ?>
        <div class="form-alert success">Thank you! Your volunteer registration has been submitted.</div>
    <?php endif; ?>

    <h1>Our Qualifications and Policies</h1>

    <p>Click a role to view details</p>

    <div class="qualifications-policies-container">

        <div class="role-card" onclick="openModal('sponsor')">
            <img src="icons/sponsor.png" class="role-icon" alt="Sponsor">
            <h3>Sponsor</h3>
        </div>

        <div class="role-card" onclick="openModal('volunteer')">
            <img src="icons/volunteer.png" class="role-icon" alt="Volunteer">
            <h3>Volunteer</h3>
        </div>

        <div class="role-card" onclick="openModal('gethired')">
            <img src="icons/getHired.png" class="role-icon" alt="Get Hired">
            <h3>Get Hired</h3>
        </div>

    </div>

</section>

<div id="modal" class="modal">
    <div class="modal-content">

        <span class="close-btn" onclick="closeModal()">×</span>

        <h2 id="modal-title"></h2>

        <div class="modal-body">
            <div class="modal-card" id="modal-qualifications"></div>
            <div class="modal-card" id="modal-policies"></div>
        </div>

        <div class="modal-actions">
            <button id="register-btn">Register</button>
        </div>

    </div>
</div>

<div id="form-modal" class="modal">
    <div class="modal-content">

        <span class="close-btn" onclick="closeFormModal()">&times;</span>

        <form class="registration-form sponsor-form" action="getinvolved.php#qualifications" method="post">

            <input type="hidden" name="form_type" value="sponsor">

            <h2>Sponsor Registration</h2>
            <p>Fill out your details to become a sponsor.</p>

            <?php if (!empty($sponsorErrors)): ?>
                <div class="form-alert error">
                    <ul>
                        <?php foreach ($sponsorErrors as $err): ?>
                            <li><?php echo htmlspecialchars($err); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <input type="text" name="first" placeholder="First Name (e.g. Juan)" maxlength="50"
                   value="<?php echo htmlspecialchars($sOld['first']); ?>" required>
            <input type="text" name="last" placeholder="Last Name (e.g. Dela Cruz)" maxlength="50"
                   value="<?php echo htmlspecialchars($sOld['last']); ?>" required>
            <input type="email" name="email" placeholder="Email (e.g. sample@gmail.com)" maxlength="100"
                   value="<?php echo htmlspecialchars($sOld['email']); ?>" required>
            <input type="tel" name="phone" placeholder="Contact Number (e.g. 09123456789)" maxlength="20"
                   value="<?php echo htmlspecialchars($sOld['phone']); ?>" required>

            <textarea name="why" placeholder="Why do you want to join?" maxlength="5000" required><?php echo htmlspecialchars($sOld['why']); ?></textarea>

            <div class="role-box sponsor-box active">
                <h3>Sponsor Information</h3>

                <label>Monthly Sponsorship Amount</label>
                <input type="number" name="amount" min="1000" step="0.01"
                       value="<?php echo htmlspecialchars($sOld['amount']); ?>" required>

                <small>Minimum ₱1,000 per rescue per month</small>

                <input type="text" name="method" placeholder="Donation Method (GCash / Bank)" maxlength="100"
                       value="<?php echo htmlspecialchars($sOld['method']); ?>" required>
                <input type="text" name="rescue" placeholder="Preferred Rescue (optional)" maxlength="100"
                       value="<?php echo htmlspecialchars($sOld['rescue']); ?>">
                <textarea name="company" placeholder="Company Name (optional)" maxlength="100"><?php echo htmlspecialchars($sOld['company']); ?></textarea>
            </div>

<div class="form-agreement">
    <label>
        <input type="checkbox" required>

        <span>
        I agree to the
        <a href="#" class="open-privacy">Privacy Policy</a>
        and
        <a href="#" class="open-terms">Terms & Conditions</a>.
        </span>
    </label>
</div>

            <button type="submit">Submit Sponsor</button>
</form>

        <form class="registration-form volunteer-form" action="getinvolved.php#qualifications" method="post">

            <input type="hidden" name="form_type" value="volunteer">

            <h2>Volunteer Registration</h2>
            <p>Join our volunteer team.</p>

            <?php if (!empty($volunteerErrors)): ?>
                <div class="form-alert error">
                    <ul>
                        <?php foreach ($volunteerErrors as $err): ?>
                            <li><?php echo htmlspecialchars($err); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <input type="text" name="first" placeholder="First Name (e.g. Juan)" maxlength="50"
                   value="<?php echo htmlspecialchars($vOld['first']); ?>" required>
            <input type="text" name="last" placeholder="Last Name (e.g. Dela Cruz)" maxlength="50"
                   value="<?php echo htmlspecialchars($vOld['last']); ?>" required>
            <input type="email" name="email" placeholder="Email (e.g. sample@gmail.com)" maxlength="100"
                   value="<?php echo htmlspecialchars($vOld['email']); ?>" required>
            <input type="tel" name="phone" placeholder="Contact Number (e.g. 09123456789)" maxlength="20"
                   value="<?php echo htmlspecialchars($vOld['phone']); ?>" required>

            <textarea name="why" placeholder="Why do you want to join?" maxlength="5000" required><?php echo htmlspecialchars($vOld['why']); ?></textarea>

            <div class="role-box volunteer-box active">
                <h3>Volunteer Information</h3>

                <input type="text" name="availability" placeholder="Availability (e.g. 2–3 days/week)" maxlength="100"
                       value="<?php echo htmlspecialchars($vOld['availability']); ?>" required>
                <input type="text" name="task" placeholder="Preferred Tasks (feeding, cleaning, events)" maxlength="100"
                       value="<?php echo htmlspecialchars($vOld['task']); ?>" required>
                <input type="text" name="experience" placeholder="Experience with animals (optional)" maxlength="1000"
                       value="<?php echo htmlspecialchars($vOld['experience']); ?>">
                <input type="tel" name="emergency" placeholder="Emergency Contact Number (e.g. 09123456789)" maxlength="20"
                       value="<?php echo htmlspecialchars($vOld['emergency']); ?>" required>
            </div>

<div class="form-agreement">
    <label>
        <input type="checkbox" required>

        <span>
        I agree to the
        <a href="#" class="open-privacy">Privacy Policy</a>
        and
        <a href="#" class="open-terms">Terms & Conditions</a>.
        </span>
    </label>
</div>

        <button type="submit">Submit Volunteer</button>
</form>

        <form class="registration-form hire-form" action="getinvolved.php#qualifications" method="post">

            <input type="hidden" name="form_type" value="hire">

            <h2>Job Application</h2>
            <p>Apply to join our team.</p>

            <?php if (!empty($errors)): ?>
                <div class="form-alert error">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?php echo htmlspecialchars($err); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <input type="text" name="first" placeholder="First Name (e.g. Juan)" maxlength="50"
                   value="<?php echo htmlspecialchars($old['first']); ?>" required>
            <input type="text" name="last" placeholder="Last Name (e.g. Dela Cruz)" maxlength="50"
                   value="<?php echo htmlspecialchars($old['last']); ?>" required>
            <input type="email" name="email" placeholder="Email (e.g. sample@gmail.com)" maxlength="100"
                   value="<?php echo htmlspecialchars($old['email']); ?>" required>
            <input type="tel" name="phone" placeholder="Contact Number (e.g. 09123456789)" maxlength="20"
                   value="<?php echo htmlspecialchars($old['phone']); ?>" required>

            <textarea name="why" placeholder="Why do you want to join?" maxlength="5000" required><?php echo htmlspecialchars($old['why']); ?></textarea>

            <div class="role-box hired-box active">
                <h3>Employment Information</h3>

                <input type="text" name="experience" placeholder="Relevant Experience (animal care, vet, etc.)" maxlength="1000"
                       value="<?php echo htmlspecialchars($old['experience']); ?>" required>
                <input type="text" name="position" placeholder="Preferred Position" maxlength="100"
                       value="<?php echo htmlspecialchars($old['position']); ?>" required>
                <input type="text" name="schedule" placeholder="Work Schedule (full-time / part-time)" maxlength="100"
                       value="<?php echo htmlspecialchars($old['schedule']); ?>">
                <input type="text" name="previous" placeholder="Previous Work Experience (optional)" maxlength="1000"
                       value="<?php echo htmlspecialchars($old['previous']); ?>">
            </div>

<div class="form-agreement">
    <label>
        <input type="checkbox" required>

        <span>
        I agree to the
        <a href="#" class="open-privacy">Privacy Policy</a>
        and
        <a href="#" class="open-terms">Terms & Conditions</a>.
        </span>
    </label>
</div>

            <button type="submit">Submit Application</button>
</form>
    </div>
</div>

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
                <li><a href="#" class="open-terms">TERMS & CONDITIONS</a></li>
                <li><a href="#">SITE MAP</a></li>
                <li><a href="contactus.php">CONTACT US</a></li>
            </ul>
        </div>
    </div>
</footer>

<script>
let selectedRole = "";

function openModal(role) {
    selectedRole = role;
    document.getElementById("modal").style.display = "flex";

    if(role === "sponsor") {
        document.getElementById("modal-title").innerText = "Sponsor";

        document.getElementById("modal-qualifications").innerHTML = `
            <h3>Qualifications</h3>
            <ul>
                <li>Willing to sponsor at least ₱1,000 per rescue per month</li>
                <li>Open to supporting either a specific rescue or general shelter needs</li>
                <li>Able to provide financial support through approved donation channels</li>
                <li>Understands that sponsorship is a support system, not ownership</li>
                <li>Committed to helping improve the welfare of rescued animals</li>
            </ul>
        `;

        document.getElementById("modal-policies").innerHTML = `
            <h3>Policies</h3>
            <ul>
                <li> ₱1,000 sponsorship covers approximately one month of care per rescue</li>
                <li> Monthly sponsorship directly supports food, medical care, and shelter maintenance</li>
                <li> Sponsors may receive progress updates, but scheduling depends on shelter capacity</li>
                <li> Sponsorship does not guarantee exclusive control over a rescue</li>
                <li> All sponsorships are non-refundable once processed</li>
            </ul>
        `;
    }

    else if(role === "volunteer") {
        document.getElementById("modal-title").innerText = "Volunteer";

        document.getElementById("modal-qualifications").innerHTML = `
            <h3>Qualifications</h3>
            <ul>
                <li> Must be at least 18 years old</li>
                <li> Must be able to commit at least 4–8 hours per week</li>
                <li> Must be physically able to assist in light to moderate shelter tasks</li>
                <li> Must be willing to undergo orientation before starting</li>
                <li> Must demonstrate genuine willingness to work with animals</li>
            </ul>
        `;

        document.getElementById("modal-policies").innerHTML = `
            <h3>Policies</h3>
            <ul>
                <li> All volunteers must complete orientation before being assigned tasks</li>
                <li> Volunteers are assigned based on shelter needs and availability</li>
                <li> Strict adherence to animal handling guidelines is required at all times</li>
                <li> Volunteers must respect schedules and notify in advance for absences</li>
                <li> Only trained staff may handle medical or high-risk procedures</li>
            </ul>
        `;
    }

    else if(role === "gethired") {
        document.getElementById("modal-title").innerText = "Get Hired";

        document.getElementById("modal-qualifications").innerHTML = `
            <h3>Qualifications</h3>
            <ul>
                <li> Must have relevant experience in animal care, veterinary work, or related field</li>
                <li> Must be able to work full-time or scheduled shifts depending on role assignment</li>
                <li> Must demonstrate strong responsibility in handling animals and shelter tasks</li>
                <li> Must pass interview and basic skill assessment</li>
                <li> Must be willing to work in a team-based environment</li>
            </ul>
        `;

        document.getElementById("modal-policies").innerHTML = `
            <h3>Policies</h3>
            <ul>
                <li> Employees must strictly follow assigned schedules and duties</li>
                <li> All staff must comply with animal welfare and safety protocols at all times</li>
                <li> Confidentiality of shelter records, cases, and internal operations must be maintained</li>
                <li> Performance is reviewed regularly to ensure quality of care and efficiency</li>
                <li> Violations of shelter policies may result in disciplinary action or termination</li>
            </ul>
        `;
    }
}

document.addEventListener("DOMContentLoaded", function () {
    document.getElementById("register-btn").addEventListener("click", function () {
        closeModal();
        openForm(selectedRole);
    });
});

function openForm(role) {
    document.getElementById("form-modal").style.display = "flex";

    document.querySelectorAll(".registration-form").forEach(form => {
        form.classList.remove("active");
    });

    if (role === "sponsor") {
        document.querySelector(".sponsor-form").classList.add("active");
    }

    else if (role === "volunteer") {
        document.querySelector(".volunteer-form").classList.add("active");
    }

    else if (role === "gethired") {
        document.querySelector(".hire-form").classList.add("active");
    }
}

function closeFormModal() {
    document.getElementById("form-modal").style.display = "none";
}

function closeModal() {
    document.getElementById("modal").style.display = "none";
}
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
            <form action="getinvolved.php" method="POST" id="donationForm">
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

<script>
document.addEventListener("DOMContentLoaded", () => {

    const donateModal = document.getElementById("donateModal");

    function openDonate() {
        donateModal.classList.add("active");
    }

    function closeDonate(e) {
        if (e.target === donateModal) {
            donateModal.classList.remove("active");
        }
    }

    document.querySelectorAll(".btn-donate-nav, .open-donate, .btn-donate-main")
        .forEach(btn => {
            btn.addEventListener("click", (e) => {
                e.preventDefault();
                openDonate();
            });
        });

    donateModal.addEventListener("click", closeDonate);

    const amountBtns = document.querySelectorAll(".amount-btn");
    const donationInput = document.getElementById("donation-input");
    const isCustom = document.getElementById("is-custom");
    const donationType = document.getElementById("donation-type");

    amountBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            amountBtns.forEach(b => b.classList.remove("active"));
            btn.classList.add("active");

            donationInput.value =
                "₱ " + Number(btn.dataset.amount).toLocaleString();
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
            donationType.value = btn.dataset.type;
        });
    });

    const termsModal = document.getElementById("termsModal");
    const privacyModal = document.getElementById("privacyModal");

    document.querySelectorAll(".open-terms").forEach(link => {
        link.addEventListener("click", (e) => {
            e.preventDefault();
            termsModal.classList.add("active");
        });
    });

    document.querySelectorAll(".open-privacy").forEach(link => {
        link.addEventListener("click", (e) => {
            e.preventDefault();
            privacyModal.classList.add("active");
        });
    });

    document.getElementById("termsCloseBtn").onclick = () =>
        termsModal.classList.remove("active");

    document.getElementById("privacyCloseBtn").onclick = () =>
        privacyModal.classList.remove("active");

    document.getElementById("termsAgreeBtn").onclick = () =>
        termsModal.classList.remove("active");

    termsModal.addEventListener("click", (e) => {
        if (e.target === termsModal) termsModal.classList.remove("active");
    });

    privacyModal.addEventListener("click", (e) => {
        if (e.target === privacyModal) privacyModal.classList.remove("active");
    });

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

<div class="popup-wrapper" id="privacyModal">
    <div class="terms-popup">

        <div class="terms-header">
            <h2>Privacy Policy</h2>
            <p class="terms-subtitle">Supremo Furbabies Website</p>
            <button class="terms-close-btn" id="privacyCloseBtn">✕</button>
        </div>

        <div class="terms-body">

            <p>
                We collect personal information including your name,
                contact details, email address, and submitted application
                information solely for processing volunteer, sponsorship,
                donation, and employment applications within Supremo Furbabies.
            </p>

            <br>

            <p>
                All submitted information remains strictly confidential
                and will never be sold, rented, or shared with third
                parties for marketing purposes.
            </p>

            <br>

            <p>
                Data may only be accessed by authorized staff,
                veterinarians, or partner organizations when necessary
                for rescue operations and animal welfare services.
            </p>

            <br>

            <p>
                By submitting forms on this website, users consent
                to the collection and use of their information for
                shelter-related communication and processes.
            </p>

        </div>
    </div>
</div>

<script>

const termsModal = document.getElementById("termsModal");

document.querySelectorAll(".open-terms").forEach(link => {
    link.addEventListener("click", (e) => {
        e.preventDefault();
        termsModal.classList.add("active");
    });
});

document.getElementById("termsCloseBtn").addEventListener("click", () => {
    termsModal.classList.remove("active");
});

document.getElementById("termsAgreeBtn").addEventListener("click", () => {
    termsModal.classList.remove("active");
});

termsModal.addEventListener("click", (e) => {
    if (e.target === termsModal) termsModal.classList.remove("active");
});

const privacyModal = document.getElementById("privacyModal");

document.querySelectorAll(".open-privacy").forEach(link => {
    link.addEventListener("click", (e) => {
        e.preventDefault();
        privacyModal.classList.add("active");
    });
});

document.getElementById("privacyCloseBtn").addEventListener("click", () => {
    privacyModal.classList.remove("active");
});

privacyModal.addEventListener("click", (e) => {
    if (e.target === privacyModal) {
        privacyModal.classList.remove("active");
    }
});
</script>

<?php if ($reopenHire || $reopenSponsor || $reopenVolunteer): ?>
<script>
document.addEventListener("DOMContentLoaded", function () {
    openForm("<?php echo $reopenSponsor ? 'sponsor' : ($reopenVolunteer ? 'volunteer' : 'gethired'); ?>");
});
</script>
<?php endif; ?>

</body>
</html>
<?php
mysqli_close($conn);
?>