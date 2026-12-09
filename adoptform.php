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

$self = basename($_SERVER["PHP_SELF"]);

// Pets that can still be adopted (furbabies table)
$pets = array();
$petRes = mysqli_query($conn, "SELECT petName, petCategory FROM furbabies WHERE adoptionStatus = 'Available' ORDER BY petName");
if ($petRes) {
    while ($row = mysqli_fetch_assoc($petRes)) {
        $pets[] = $row;
    }
    mysqli_free_result($petRes);
}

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
    $old["pet"] = trim($_GET["pet"]);
}

/* Logged-in users: the request is always saved under their account email,
   so it shows up in their profile / notifications. */
$accountEmail = (isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true && !empty($_SESSION["email"]))
    ? trim((string) $_SESSION["email"]) : "";
if ($accountEmail !== "") {
    $old["email"] = $accountEmail;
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

    if ($accountEmail !== "") {
        $old["email"] = $accountEmail;
    }

    $phone = preg_replace('/[\s\-]/', '', $old["phone"]);

    $petVal = false;
    foreach ($pets as $p) {
        if (strcasecmp($p["petName"], $old["pet"]) === 0) {
            $petVal = $p["petName"];
            break;
        }
    }
    if ($petVal === false) {
        $errors[] = "Please choose a pet from the available furbabies list.";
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
                $petVal, $old["first"], $old["last"], $phone, $old["email"],
                $old["residence"], $occupation, $old["birth"], $old["company"], $old["social"],
                $statusVal, $prompts, $previousVal, $animalVal, $specificVal,
                $old["ideal"], $old["move"], $household, $allergyVal);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION["adoption_success"] = true;
                header("Location: " . $self . "#adoption-form");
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
  <title>Adoption Form</title>
  <link rel="stylesheet" href="donatepopup-style.css">
  <link rel="stylesheet" href="terms-style.css">
  <style>
/* ===== Form page styles (embedded so they always load) ===== */
body {
    opacity: 0;
    animation: fadeInPage 0.8s ease forwards;
}

@keyframes fadeInPage {
    to {
        opacity: 1;
    }
}

* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
  font-family: 'Alice', serif;
}

.navbar {
    width: 100%;
    height: 65px;
    min-height: 65px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 50px;

    position: fixed;
    top: 0;
    left: 0;
    z-index: 1000;

    background: rgba(0, 0, 0, 0.65);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);

    transition: 0.3s ease;
}

.logo {
    flex-shrink: 0;
}

.logo img {
    height: 50px;
    width: auto;
    display: block;
}

.nav-links {
    list-style: none;
    display: flex;
    align-items: center;
    gap: 25px;
    margin: 0;
    padding: 0;
}

.nav-links li {
    display: flex;
    align-items: center;
}

.nav-links li a {
    text-decoration: none;
    color: white;
    font-weight: 600;
    line-height: 1;
    display: inline-block;
    transition: color 0.3s ease;
}

.nav-links a.active {
    color: #e6a765;
    text-decoration: underline;
    text-decoration-color: #e6a765;
    text-underline-offset: 5px;
    padding-bottom: 0;
    border-bottom: none;
}

.nav-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

/* --- HOVER DROPDOWN LOGIC --- */

.dropdown {
    position: relative;
}

/* Itatago ang menu sa simula */
.dropdown-content {
    display: none; 
    position: absolute;
    background-color: white;
    min-width: 180px;
    box-shadow: 0px 8px 16px rgba(0,0,0,0.2);
    border-radius: 5px;
    padding: 10px 0;
    top: 100%; /* Dikit sa ilalim ng text */
    left: 0;
    list-style: none;
    
}

/* LALABAS ANG MENU PAG NADAANAN NG KURSOR */
.dropdown:hover .dropdown-content {
    display: block;
}

.dropdown-content li a {
    color: #333 !important;
    padding: 10px 20px;
    display: block;
    font-size: 14px;
}

.dropdown-content li a:hover {
    background-color: #f1f1f1;
    color: #e6a765 !important;
}

/* Buttons and Hero Text */
.btn-donate-nav {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #e6a765;
    padding: 10px 25px;
    margin-left: 15px;
    border-radius: 8px;
    color: white;
    font-weight: bold;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    transition: 0.3s ease;
}

.btn-donate-nav:hover {
    background-color: #d48f4d;
    color: white;
    transform: scale(1.05);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
}

/* FOOTER */
.main-footer {
  background-color: #000000;
  color: white;
  padding: 60px 50px;
  font-family: 'Alice', serif;
  margin-top: 50px;
}

.footer-container {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  max-width: 1200px;
  margin: 0 auto;
  gap: 40px;
}

.footer-brand {
  flex: 1;
}

.footer-logo {
  font-size: 2.5rem;
  font-weight: 900;
  line-height: 1.1;
  margin-bottom: 20px;
}

.social-links {
  display: flex;
  gap: 15px;
}

.social-links img {
  width: 35px;
  height: 35px;
  transition: transform 0.3s ease;
  color: #f29b59;
}

.footer-mailing {
  flex: 2;
}

.footer-mailing h3 {
  font-size: 2rem;
  font-weight: 800;
  margin-bottom: 10px;
}

.footer-mailing p {
  color: #ffffff;
  font-size: 1.1rem;
  margin-bottom: 20px;
  max-width: 400px;
}

.footer-input {
  width: 100%;
  max-width: 450px;
  padding: 12px 20px;
  border: none;
  border-radius: 4px;
  font-size: 1rem;
}

.footer-links {
  flex: 1;
}

.footer-links ul {
  list-style: none;
  text-align: left;
}

.footer-links li {
  margin-bottom: 15px;
}

.footer-links a {
  color: white;
  text-decoration: none;
  font-size: 0.9rem;
  font-weight: 600;
  letter-spacing: 1px;
  transition: color 0.3s;
}

.footer-links a:hover {
  color: #f29b59;
}

@media (max-width: 768px) {
  .footer-container {
    flex-direction: column;
    text-align: center;
  }

  .footer-links ul {
    text-align: center;
  }

  .social-links {
    justify-content: center;
  }

  .footer-mailing p {
    margin-left: auto;
    margin-right: auto;
  }
}

html {
    scroll-behavior: smooth;
}

body.adoption-page {
    background: #fffaec;
}

.page-header {
    position: relative;
    z-index: 1000;
}

.adoption-form-section {
    padding: 110px 20px 40px;
    background: #fffaec;
}

.form-container {
    max-width: 760px;
    margin: 0 auto;
    background: #fff;
    border: 1px solid #d9d0bb;
    border-radius: 12px;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
    padding: 34px 38px 40px;
    scroll-margin-top: 90px;
}

.form-container h2 {
    text-align: center;
    color: #8a5238;
    font-size: 30px;
    margin-bottom: 24px;
}

.adoption-form label {
    display: block;
    margin: 16px 0 6px;
    font-weight: 700;
    font-size: 16px;
    color: #6b4935;
}

.adoption-form input[type="text"],
.adoption-form input[type="tel"],
.adoption-form input[type="email"],
.adoption-form input[type="url"],
.adoption-form input[type="date"],
.adoption-form textarea {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
    background: #fff;
    color: #333;
}

.adoption-form input:focus,
.adoption-form textarea:focus {
    outline: none;
    border-color: #e8a860;
    box-shadow: 0 0 0 3px rgba(232, 168, 96, 0.2);
}

.adoption-form textarea {
    min-height: 130px;
    resize: vertical;
}

.radio-group,
.checkbox-group {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 24px;
    padding: 4px 0;
}

.adoption-form .radio-group label,
.adoption-form .checkbox-group label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-weight: 400;
    font-size: 16px;
    color: #333;
    cursor: pointer;
}

.adoption-form input[type="radio"],
.adoption-form input[type="checkbox"] {
    width: 17px;
    height: 17px;
    accent-color: #e8a860;
    cursor: pointer;
}

.btn-submit {
    display: block;
    width: 100%;
    margin-top: 28px;
    padding: 14px;
    background: #e8a860;
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 18px;
    font-weight: bold;
    cursor: pointer;
    transition: background 0.2s ease, transform 0.2s ease;
}

.btn-submit:hover {
    background: #d4944b;
    transform: translateY(-1px);
}

.email-input-wrapper {
    width: 100%;
}

@media (max-width: 600px) {
    .adoption-form-section {
        padding: 100px 12px 30px;
    }

    .form-container {
        padding: 24px 18px 28px;
    }

    .form-container h2 {
        font-size: 24px;
    }
}


/* =====================================================
   USER NAVBAR EXTRAS (login / sign up buttons, hamburger)
   ===================================================== */

.nav-links a.active {
    color: #e6a765;
}

.btn-login,
.btn-signup {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    color: white !important;
    background-color: #e6a765 !important;
    font-weight: bold;
    font-size: 14px;
    padding: 9px 15px;
    border-radius: 8px;
    white-space: nowrap;
    border: none;
    cursor: pointer;
    transition: 0.3s ease;
}

.btn-signup { margin-left: 8px; }

.btn-login:hover,
.btn-signup:hover {
    background-color: #d48f4d !important;
}

.hamburger {
    display: none;
    flex-direction: column;
    justify-content: center;
    gap: 5px;
    width: 34px;
    height: 34px;
    background: none;
    border: none;
    cursor: pointer;
    z-index: 1002;
}

.hamburger span {
    display: block;
    width: 100%;
    height: 3px;
    background: white;
    border-radius: 2px;
}

@media (max-width: 1100px) {

    .navbar { padding: 8px 20px; }

    .hamburger { display: flex; }

    .nav-links {
        display: none;
        position: fixed;
        top: 65px;
        left: 0;
        width: 100%;
        flex-direction: column;
        align-items: flex-start;
        gap: 0;
        background: rgba(0, 0, 0, 0.95);
        padding: 10px 0;
        z-index: 1001;
        max-height: calc(100vh - 65px);
        overflow-y: auto;
    }

    .nav-links.open { display: flex; }

    .nav-links li { width: 100%; }

    .nav-links li a {
        display: block;
        width: 100%;
        padding: 14px 25px;
    }

    .dropdown-content {
        position: static;
        box-shadow: none;
        background: rgba(255, 255, 255, 0.05);
        border-radius: 0;
    }

    .dropdown-content li a {
        color: white !important;
        padding-left: 40px;
    }

    .dropdown-content li a:hover {
        background-color: rgba(255, 255, 255, 0.1);
        color: #e6a765 !important;
    }

    .nav-actions { gap: 6px; }

    .btn-login,
    .btn-signup,
    .btn-donate-nav {
        padding: 7px 10px !important;
        font-size: 0.75rem !important;
    }

    .btn-donate-nav { margin-left: 4px; }
}

/* =====================================================
   FORM EXTRAS
   ===================================================== */

.adoption-form select {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
    background: #fff;
    color: #333;
}

.adoption-form select:focus {
    outline: none;
    border-color: #e8a860;
    box-shadow: 0 0 0 3px rgba(232, 168, 96, 0.2);
}

.empty-note {
    color: #806f5a;
    font-size: 16px;
}

.nav-links li a { font-size: 14px; }

/* =====================================================
   TERMS & CONDITIONS POP-UP (opens on page load)
   ===================================================== */

.terms-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.65);
    justify-content: center;
    align-items: center;
    z-index: 99999;
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
}

.terms-overlay.active {
    display: flex;
}


/* =====================================================
   FORM FIXES
   ===================================================== */

/* Terms pop-up (#termsModal in adoptform.php). It was unstyled here because the old
   rules above target .terms-overlay. :where() keeps specificity at 0, so terms-style.css
   still wins for anything it already defines; these only fill the gaps.
   adoptform.php shows it by setting display:flex from JS. */
:where(#termsModal) {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 99999;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(0, 0, 0, 0.65);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
}

:where(#termsModal .modal-content) {
    width: 100%;
    max-width: 640px;
    max-height: 88vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 12px;
    padding: 30px 34px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.35);
}

:where(#termsModal .modal-content h2) {
    text-align: center;
    color: #8a5238;
    font-size: 22px;
    line-height: 1.3;
    margin-bottom: 18px;
}

:where(#termsModal .modal-content ul) {
    padding-left: 20px;
    margin-bottom: 22px;
}

:where(#termsModal .modal-content li) {
    margin-bottom: 8px;
    font-size: 15px;
    line-height: 1.5;
    color: #333;
}

:where(#acceptBtn) {
    display: block;
    width: 100%;
    padding: 12px;
    border: none;
    border-radius: 8px;
    background: #e8a860;
    color: #fff;
    font-size: 17px;
    font-weight: bold;
    cursor: pointer;
    transition: background 0.2s ease;
}

:where(#acceptBtn):hover {
    background: #d4944b;
}

/* Form controls */
.adoption-form ::placeholder {
    color: #9a9a9a;
}

.adoption-form input[readonly] {
    background: #f3efe4;
    color: #6b6b6b;
    cursor: not-allowed;
}

.adoption-form select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 36px;
    cursor: pointer;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'><path d='M1 1l5 5 5-5' fill='none' stroke='%23806f5a' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 12px center;
    background-size: 12px 8px;
}

.adoption-form input[type="radio"]:focus-visible,
.adoption-form input[type="checkbox"]:focus-visible {
    outline: 3px solid rgba(232, 168, 96, 0.5);
    outline-offset: 2px;
}

.btn-submit:active {
    transform: translateY(0);
}

.btn-submit:focus-visible {
    outline: 3px solid rgba(232, 168, 96, 0.5);
    outline-offset: 2px;
}

/* Tablet / phone */
@media (max-width: 1100px) {
    /* Show the dropdown links inside the opened hamburger menu (there is no hover on touch) */
    .nav-links.open .dropdown-content {
        display: block;
    }
}

@media (max-width: 600px) {
    /* 16px stops iOS from zooming into the field on focus */
    .adoption-form input[type="text"],
    .adoption-form input[type="tel"],
    .adoption-form input[type="email"],
    .adoption-form input[type="url"],
    .adoption-form input[type="date"],
    .adoption-form select,
    .adoption-form textarea {
        font-size: 16px;
    }

    .radio-group,
    .checkbox-group {
        flex-direction: column;
        gap: 10px;
    }

    :where(#termsModal .modal-content) {
        padding: 22px 18px;
    }
}
  </style>
  <style>
    .form-alert { padding: 12px 16px; border-radius: 6px; margin: 0 0 16px; font-size: 15px; text-align: left; }
    .form-alert.success { background: #e6f6ea; color: #1e6b34; border: 1px solid #b7e1c1; }
    .form-alert.error   { background: #fdecec; color: #9b1c1c; border: 1px solid #f3bcbc; }
    .form-alert ul { margin: 0; padding-left: 18px; }
  </style>
<link rel="stylesheet" href="footer.css">
</head>
<body class="adoption-page">

  <div id="termsModal" class="modal">
  <div class="modal-content">
    
    <h2>TERMS AND CONDITIONS <br>FOR ADOPTION</h2>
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
    <button id="acceptBtn">ACCEPT</button>
  </div>
</div>

  <header class="page-header">
     <nav class="navbar">
            <div class="logo">
                <a href = "home.php">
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
                    <a href="ourfurbabies.php" class="dropbtn active">Our Furbabies ▾</a>
                    <ul class="dropdown-content">
                        <li><a href="ourfurbabies.php#filters">Adopt &amp; Rescues</a></li>
                        <li><a href="donate.php">Donate</a></li>
                    </ul>
                </li>

                <li><a href="getinvolved.php">Get Involved</a> </li>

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

                <button type="button" class="hamburger" id="hamburger" aria-label="Open menu" aria-expanded="false">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </nav>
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

      <form action="<?php echo htmlspecialchars($self); ?>#adoption-form" method="post" class="adoption-form">
        
        <label for="pet-name">Pet you want to adopt *</label>
        <?php if (empty($pets)): ?>
          <p class="empty-note">All of our furbabies have found homes for now. Please check back soon!</p>
        <?php else: ?>
        <select id="pet-name" name="pet" required>
          <option value="">-- Select a furbaby --</option>
          <?php foreach ($pets as $p): ?>
            <option value="<?php echo htmlspecialchars($p['petName']); ?>"<?php echo chk($old['pet'], $p['petName']) ? ' selected' : ''; ?>>
              <?php echo htmlspecialchars($p['petName'] . ' (' . $p['petCategory'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php endif; ?>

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
               value="<?php echo htmlspecialchars($old['email']); ?>" <?php echo $accountEmail !== "" ? 'readonly' : ''; ?> required>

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
        nav.style.background = "rgba(0,0,0,0.65)";
        nav.style.boxShadow = "none";
      }
    });

    window.onload = function() {
    const modal = document.getElementById("termsModal");
    const acceptBtn = document.getElementById("acceptBtn");

    if (<?php echo $showTerms ? 'true' : 'false'; ?>) {
      modal.style.display = "flex";
    }

    acceptBtn.onclick = function() {
      modal.style.display = "none";
    };
  };

  const closeBtn = document.querySelector(".close-btn");
const modal = document.getElementById("termsModal");

if (closeBtn) {
  closeBtn.onclick = function() {
    modal.style.display = "none";
  };
}
  </script>

<script>
  (function () {
    var burger = document.getElementById("hamburger");
    var links  = document.querySelector(".nav-links");
    if (!burger || !links) { return; }
    burger.addEventListener("click", function () {
      var open = links.classList.toggle("open");
      burger.setAttribute("aria-expanded", open ? "true" : "false");
    });
  })();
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

    document.querySelectorAll(".open-donate, .btn-donate-main").forEach(btn => {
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