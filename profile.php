<?php
session_start();
require_once dirname(__FILE__) . "/donation_methods.php";
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true) {
    header("Location: login.php");
    exit();
}

$username = isset($_SESSION["username"]) ? $_SESSION["username"] : "Username";
$fullname = isset($_SESSION["fullname"]) ? $_SESSION["fullname"] : $username;
$email    = isset($_SESSION["email"]) ? $_SESSION["email"] : "user@gmail.com";

/* First name shown on the nav bar profile button (falls back to the username) */
$navFullName = !empty($_SESSION["firstname"]) ? trim($_SESSION["firstname"]) : trim($username);
$navParts     = preg_split('/[\s_.\-]+/', $navFullName, -1, PREG_SPLIT_NO_EMPTY);
$navFirstName = isset($navParts[0]) ? $navParts[0] : "Profile";

/* Set to true while developing to see which query failed (shown at the top of the page).
   Keep it false on a live site. Errors are always written to the PHP error log. */
$DEBUG = false;
$dbWarnings = array();

/* Throw exceptions on DB errors. Both flags are needed: STRICT alone does not
   throw on older PHP versions, and a failed prepare() would return false. */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8");
}

function fmt_date($v, $format = "M d, Y") {
    if ($v === null || $v === "") {
        return "-";
    }
    $t = strtotime((string) $v);
    return $t === false ? "-" : date($format, $t);
}

function db_connect() {
    $c = new mysqli("localhost", "supremo", "", "db_supremo");
    $c->set_charset("utf8");
    return $c;
}

/* prepare() that always throws when it fails, whatever the mysqli report mode is */
function prep($db, $sql) {
    $s = $db->prepare($sql);
    if (!$s) {
        throw new Exception("SQL error: " . $db->error);
    }
    return $s;
}

/* Log a caught DB error and remember it for the $DEBUG box */
function note_err($e) {
    global $dbWarnings;
    error_log($e->getMessage());
    $dbWarnings[] = $e->getMessage();
}

/* hash_equals() only exists from PHP 5.6 */
if (!function_exists("hash_equals")) {
    function hash_equals($a, $b) {
        $a = (string) $a; $b = (string) $b;
        if (strlen($a) !== strlen($b)) {
            return false;
        }
        $r = 0;
        for ($i = 0; $i < strlen($a); $i++) {
            $r |= ord($a[$i]) ^ ord($b[$i]);
        }
        return $r === 0;
    }
}

/* CSRF token for both forms on this page */
if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = function_exists("random_bytes")
        ? bin2hex(random_bytes(32))
        : bin2hex(openssl_random_pseudo_bytes(32));
}
$csrf = $_SESSION["csrf"];

function csrf_ok() {
    return isset($_POST["csrf"], $_SESSION["csrf"])
        && hash_equals($_SESSION["csrf"], (string) $_POST["csrf"]);
}

/* ---------- Mark notifications as read ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && (isset($_POST["action"]) ? $_POST["action"] : "") === "mark_read") {
    if (csrf_ok()) {
        try {
            $db = db_connect();
            $m = prep($db, "UPDATE petadoption_form SET userSeen = 1 WHERE emailAddress = ? AND requestStatus <> 'Pending'");
            $m->bind_param("s", $email);
            $m->execute();
            $m->close();
            $m2 = prep($db, "UPDATE admin_messages SET isRead = 1 WHERE recipientEmail = ?");
            $m2->bind_param("s", $email);
            $m2->execute();
            $m2->close();
            $db->close();
        } catch (Exception $e) {
            error_log($e->getMessage());
        }
    }
    header("Location: profile.php");
    exit;
}

function cut_text($v, $n) {
    $v = (string) $v;
    return function_exists("mb_substr") ? mb_substr($v, 0, $n, "UTF-8") : substr($v, 0, $n);
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && (isset($_POST["action"]) ? $_POST["action"] : "") === "send_reply") {
    $replyText    = trim(isset($_POST["reply_message"]) ? (string) $_POST["reply_message"] : "");
    $replySubject = trim(isset($_POST["reply_subject"]) ? (string) $_POST["reply_subject"] : "");

    if (!csrf_ok()) {
        $_SESSION["reply_flash"] = array("error", "Your session expired. Please reload the page and try again.");
    } elseif ($replyText === "" || strlen($replyText) > 400) {
        $_SESSION["reply_flash"] = array("error", "Please enter a reply (max 400 characters).");
    } else {
        try {
            $rdb   = db_connect();
            $phone = "0000000000";
            $pq    = prep($rdb, "SELECT phoneNumber FROM contactus WHERE emailAddress = ? ORDER BY contactUs_num DESC LIMIT 1");
            $pq->bind_param("s", $email);
            $pq->execute();
            $pv = "";
            $pq->bind_result($pv);
            if ($pq->fetch() && $pv !== "") {
                $phone = (string) $pv;
            }
            $pq->close();

            $fullMsg = cut_text("Re: " . cut_text($replySubject, 60) . ": " . $replyText, 500);
            $rName   = cut_text($fullname, 100);

            $ins = prep($rdb, "INSERT INTO contactus (fullName, phoneNumber, emailAddress, contactUsMessage) VALUES (?, ?, ?, ?)");
            $ins->bind_param("ssss", $rName, $phone, $email, $fullMsg);
            $ins->execute();
            $ins->close();
            $rdb->close();
            $_SESSION["reply_flash"] = array("success", "Your reply was sent to the admin.");
        } catch (Exception $e) {
            error_log($e->getMessage());
            $_SESSION["reply_flash"] = array("error", "Sorry, we couldn't send your reply. Please try again.");
        }
    }
    header("Location: profile.php#notifications");
    exit;
}

/* ---------- Donation form ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $_SESSION["donation_error"] = "Your session expired. Please reload the page and try again.";
        header("Location: profile.php?donation=error");
        exit;
    }

    $firstName = trim(isset($_POST["firstName"]) ? $_POST["firstName"] : "");
    $lastName  = trim(isset($_POST["lastName"]) ? $_POST["lastName"] : "");
    $donorMail = trim(isset($_POST["emailAddress"]) ? $_POST["emailAddress"] : "");
    $method    = isset($_POST["paymentMethod"]) ? $_POST["paymentMethod"] : "";
    $type      = isset($_POST["donationType"]) ? $_POST["donationType"] : "once";
    $isCustom  = (isset($_POST["isCustom"]) ? $_POST["isCustom"] : "0") === "1";
    $amount    = (float) preg_replace("/[^0-9.]/", "", isset($_POST["amount"]) ? $_POST["amount"] : "");

    $allowedMethods = $DONATION_METHODS;

    if (
        $firstName === "" || $lastName === "" ||
        strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($donorMail) > 100 ||
        !filter_var($donorMail, FILTER_VALIDATE_EMAIL) ||
        !in_array($method, $allowedMethods, true) ||
        $amount <= 0 || $amount > 99999999.99
    ) {
        $_SESSION["donation_error"] = "Please fill in all fields correctly (name, valid email, amount and payment method).";
        header("Location: profile.php?donation=error");
        exit;
    }

    $currency     = "PHP";
    $customAmount = $isCustom ? $amount : null;
    $donationDate = date("Y-m-d");

    try {
        $conn = db_connect();

        $stmt = prep($conn, 
            "INSERT INTO `donateus_pop-up`
            (firstName, lastName, emailAddress, donationAmount, currency, customAmount, paymentMethod, donationDate)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "sssdsdss",
            $firstName, $lastName, $donorMail, $amount, $currency, $customAmount, $method, $donationDate
        );
        $stmt->execute();
        $newId = $conn->insert_id;
        $stmt->close();

        if ($type === "monthly") {
            $upd = prep($conn, "UPDATE `donateus_pop-up` SET recurringID = ? WHERE `donteus_pop-up_Num` = ?");
            $upd->bind_param("ii", $newId, $newId);
            $upd->execute();
            $upd->close();
        }

        $conn->close();
        header("Location: profile.php?donation=success");
    } catch (Exception $e) {
        /* Log the real reason, show the visitor a generic message */
        error_log($e->getMessage());
        $_SESSION["donation_error"] = "Something went wrong while saving your donation. Please try again later.";
        header("Location: profile.php?donation=error");
    }
    exit;
}

/* ---------- Page data ---------- */
$status      = (isset($_GET["donation"]) && in_array($_GET["donation"], array("success", "error"), true)) ? $_GET["donation"] : "";
$errorDetail = isset($_SESSION["donation_error"]) ? $_SESSION["donation_error"] : "";
unset($_SESSION["donation_error"]);

$totalDonated     = 0.00;
$donations        = array();
$messages         = array();
$adopted          = array();
$formerPets       = array();   /* pets the user once adopted that were later listed for adoption again */
$adoptNotes       = array();
$pendingAdoptions = array();

$db = null;
try {
    $db = db_connect();
} catch (Exception $e) {
    note_err($e);
}

if ($db) {

    /* Donations: total + latest 20 */
    try {
        $q = prep($db, 
            "SELECT COALESCE(SUM(donationAmount), 0) FROM `donateus_pop-up`
             WHERE emailAddress = ?"
        );
        $q->bind_param("s", $email);
        $q->execute();
        $sum = 0;
        $q->bind_result($sum);
        $q->fetch();
        $totalDonated = (float) $sum;
        $q->close();

        $q = prep($db, 
            "SELECT donationAmount, currency, paymentMethod, donationDate, recurringID
             FROM `donateus_pop-up`
             WHERE emailAddress = ?
             ORDER BY `donteus_pop-up_Num` DESC
             LIMIT 20"
        );
        $q->bind_param("s", $email);
        $q->execute();
        $rAmount = 0; $rCurrency = ""; $rMethod = ""; $rDate = ""; $rRecurring = null;
        $q->bind_result($rAmount, $rCurrency, $rMethod, $rDate, $rRecurring);
        while ($q->fetch()) {
            $donations[] = array(
                "amount"    => (float) $rAmount,
                "currency"  => (string) $rCurrency,
                "method"    => (string) $rMethod,
                "date"      => (string) $rDate,
                "recurring" => $rRecurring
            );
        }
        $q->close();
    } catch (Exception $e) {
        note_err($e);
    }

    /* Unread admin messages */
    try {
        $q = prep($db, 
            "SELECT subject, messageBody, sentDate
             FROM admin_messages
             WHERE recipientEmail = ? AND isRead = 0
             ORDER BY id DESC
             LIMIT 20"
        );
        $q->bind_param("s", $email);
        $q->execute();
        $mSubject = ""; $mBody = ""; $mDate = "";
        $q->bind_result($mSubject, $mBody, $mDate);
        while ($q->fetch()) {
            $messages[] = array(
                "subject" => (string) $mSubject,
                "body"    => (string) $mBody,
                "date"    => (string) $mDate
            );
        }
        $q->close();
    } catch (Exception $e) {
        note_err($e);
    }

    /* Adoption requests */
    try {
        /* relistedDate is filled when an admin lists an adopted pet for adoption again */
        $relistSel = "NULL";
        $colChk = $db->query("SHOW COLUMNS FROM petadoption_form LIKE 'relistedDate'");
        if ($colChk) {
            if ($colChk->num_rows > 0) {
                $relistSel = "p.relistedDate";
            }
            $colChk->close();
        }

        $q = prep($db, 
            "SELECT p.petToAdopt, p.requestStatus, p.adminMessage, p.decidedDate, p.userSeen, f.petImage, f.petCategory, " . $relistSel . "
             FROM petadoption_form p
             LEFT JOIN furbabies f ON f.petName = p.petToAdopt
             WHERE p.emailAddress = ?
             ORDER BY p.petAdoption_Form DESC
             LIMIT 50"
        );
        $q->bind_param("s", $email);
        $q->execute();
        $aPet = ""; $aStatus = ""; $aMsg = null; $aDate = null; $aSeen = 1; $aImg = null; $aCat = null; $aRel = null;
        $q->bind_result($aPet, $aStatus, $aMsg, $aDate, $aSeen, $aImg, $aCat, $aRel);
        while ($q->fetch()) {
            $row = array(
                "pet"      => (string) $aPet,
                "status"   => (string) $aStatus,
                "message"  => $aMsg,
                "decided"  => $aDate,
                "image"    => $aImg,
                "category" => $aCat,
                "relisted" => $aRel
            );
            if ($aStatus === "Approved") {
                if ($aRel !== null && $aRel !== "") {
                    $formerPets[] = $row;
                } else {
                    $adopted[] = $row;
                }
            }
            if ($aStatus === "Pending") {
                $pendingAdoptions[] = $row;
            }
            if ($aStatus !== "Pending" && (int) $aSeen === 0) {
                $adoptNotes[] = $row;
            }
        }
        $q->close();
    } catch (Exception $e) {
        note_err($e);
    }

    $db->close();
}

$replyFlash = isset($_SESSION["reply_flash"]) ? $_SESSION["reply_flash"] : null;
unset($_SESSION["reply_flash"]);

/* Number shown on the nav bell and the notifications box */
$bellCount = count($messages) + count($adoptNotes);
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>My Profile - Supremo Furbabies</title>

    <link rel="stylesheet" href="profile-style.css">
    <link rel="stylesheet" href="adminprofile.css">
    <link rel="stylesheet" href="donatepopup-style.css">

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

        .notify-section { max-width: 1100px; margin: 0 auto 20px; padding: 0 30px; }
        .notify-box { background: #fffaf0; border: 1px solid #d8ceb0; border-radius: 8px; padding: 16px 22px; }
        .notify-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 12px; }
        .notify-head h2 { color: #6b4935; font-size: 22px; }
        .notify-count { background: #e6a765; color: #fff; border-radius: 999px; font-size: 13px; padding: 2px 10px; margin-left: 6px; vertical-align: middle; }
        .notify-clear { background: #e6a765; color: #fff; border: none; border-radius: 6px; padding: 8px 14px; cursor: pointer; font-weight: 600; font-size: 13px; }
        .notify-clear:hover { background: #d48f4d; }
        .notify-item { border: 1px solid #b9a993; border-left-width: 5px; border-radius: 8px; background: #fff; padding: 10px 14px; margin-bottom: 10px; }
        .notify-item.approved { border-left-color: #5aa469; }
        .notify-item.declined { border-left-color: #c9594a; }
        .notify-item.message  { border-left-color: #6b8fd6; }
        .notify-item strong { display: block; color: #333; font-size: 15px; }
        .notify-item p { font-size: 13px; color: #555; margin-top: 4px; }
        .notify-item small { display: block; margin-top: 4px; color: #806f5a; font-size: 11px; }

        .donations-section { max-width: 1100px; margin: 0 auto 30px; padding: 0 30px; }
        .donations-box { background: #fffaf0; border: 1px solid #d8ceb0; border-radius: 8px; padding: 18px 22px 20px; }
        .donations-box h2 { color: #6b4935; font-size: 24px; margin-bottom: 15px; }
        .donations-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .donations-table th { text-align: left; color: #806f5a; font-size: 12px; padding: 6px 8px; border-bottom: 1px solid #d8ceb0; }
        .donations-table td { padding: 9px 8px; border-bottom: 1px solid #eadfc4; color: #333; }
        .empty-note { color: #806f5a; font-size: 14px; }
        .pending-note { margin-top: 15px; font-size: 13px; color: #7a5a1e; background: #f1e3c4; border-radius: 6px; padding: 8px 12px; }
        .animal-card.former img { filter: grayscale(60%); opacity: 0.85; }
        .animal-card .former-tag { display: inline-block; margin-top: 4px; padding: 1px 10px; border-radius: 999px; background: #f1e3c4; color: #7a5a1e; font-size: 10px; font-weight: 700; }
        .animal-card .adopted-tag { display: inline-block; margin-top: 4px; padding: 1px 10px; border-radius: 999px; background: #d4edda; color: #155724; font-size: 10px; font-weight: 700; }
        @media (max-width: 800px) {
            .notify-section, .donations-section { padding: 0 20px; }
            .donations-table { font-size: 12px; }
        }

        /* Name button and Donate button: one shared rule so they always match */
        html body .navbar .nav-buttons { display: flex !important; align-items: center !important; gap: 15px !important; }

        html body .navbar .nav-buttons a.profile-pill,
        html body .navbar .nav-buttons a.btn-donate {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            flex: 0 0 auto !important;
            box-sizing: border-box !important;
            width: 130px !important;
            min-width: 130px !important;
            max-width: 130px !important;
            height: 48px !important;
            min-height: 48px !important;
            max-height: 48px !important;
            margin: 0 !important;
            padding: 0 14px !important;
            gap: 8px !important;
            background: #e8a860 !important;
            color: #fff !important;
            border: none !important;
            border-radius: 30px !important;
            box-shadow: none !important;
            font-family: inherit !important;
            font-size: 18px !important;
            font-weight: 700 !important;
            line-height: 1 !important;
            text-decoration: none !important;
            white-space: nowrap !important;
            transform: none;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        html body .navbar .nav-buttons a.profile-pill:hover,
        html body .navbar .nav-buttons a.btn-donate:hover {
            background: #d48f4d !important;
            transform: scale(1.04);
        }

        html body .navbar .nav-buttons a.profile-pill::before,
        html body .navbar .nav-buttons a.profile-pill::after {
            content: none !important;
            display: none !important;
        }

        html body .navbar .nav-buttons a.profile-pill svg {
            width: 18px !important;
            height: 18px !important;
            margin: 0 !important;
            padding: 0 !important;
            border: none !important;
            flex: 0 0 auto;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        html body .navbar .nav-buttons a.profile-pill .profile-nav-name {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 18px !important;
            line-height: 1.2 !important;
        }

        /* Notification bell: always visible for logged-in users, number shows only when there is something new */
        html body .navbar .nav-buttons .nav-bell {
            position: relative !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            flex: 0 0 auto !important;
            box-sizing: border-box !important;
            width: 48px !important;
            height: 48px !important;
            margin: 0 !important;
            padding: 0 !important;
            border-radius: 50% !important;
            background: #e8a860 !important;
            color: #fff !important;
            border: none !important;
            box-shadow: none !important;
            text-decoration: none !important;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        html body .navbar .nav-buttons .nav-bell:hover,
        html body .navbar .nav-buttons .nav-bell:focus {
            background: #d48f4d !important;
            transform: scale(1.06);
        }

        html body .navbar .nav-buttons .nav-bell::before,
        html body .navbar .nav-buttons .nav-bell::after {
            content: none !important;
            display: none !important;
        }

        html body .navbar .nav-buttons .nav-bell svg {
            width: 22px;
            height: 22px;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        html body .navbar .nav-buttons .nav-bell .nav-notify-badge {
            position: absolute;
            top: -6px;
            right: -6px;
            min-width: 22px;
            height: 22px;
            padding: 0 6px;
            box-sizing: border-box;
            border-radius: 999px;
            background: #e53935;
            color: #fff;
            border: 2px solid #fff;
            font-size: 12px;
            font-weight: 700;
            line-height: 18px;
            text-align: center;
            animation: navNotifyPulse 1.6s ease-in-out infinite;
        }

        @keyframes navNotifyPulse {
            0%, 100% { transform: scale(1); }
            50%      { transform: scale(1.15); }
        }

        @media (max-width: 900px) {
            html body .navbar .nav-buttons a.profile-pill {
                width: 48px !important;
                min-width: 48px !important;
                padding: 0 !important;
            }

            html body .navbar .nav-buttons a.profile-pill .profile-nav-name {
                display: none;
            }
        }

        /* ===== Layout and spacing copied from the admin profile page ===== */
        html,
        body {
            min-height: 100%;
            background: url("Pictures/Home.jpg") center / cover no-repeat fixed !important;
        }

        .profile-page {
            background: url("Pictures/Home.jpg") center / cover no-repeat fixed !important;
            min-height: calc(100vh - 58px);
        }

        .profile-page .page-wrap {
            background: transparent !important;
        }

        .donation-table-wrap {
            overflow-x: auto;
            border: 1px solid #d9d0bb;
            border-radius: 10px;
            background: #fff;
            margin-bottom: 18px;
        }

        .donation-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            color: #333;
        }

        .donation-table th {
            background: #e8a860;
            color: #fff;
            text-align: left;
            padding: 12px 12px;
            font-size: 14px;
            white-space: nowrap;
        }

        .donation-table td {
            padding: 12px;
            border-bottom: 1px solid #eadfc4;
            vertical-align: top;
        }

        .donation-table tbody tr:last-child td {
            border-bottom: none;
        }

        .donation-table tbody tr:hover {
            background: #fffaec;
        }

        .view-wide .page-wrap {
            width: 100% !important;
            max-width: none !important;
            margin: 0 auto !important;
            padding-left: 16px !important;
            padding-right: 16px !important;
            box-sizing: border-box !important;
        }

        .view-wide .profile-content {
            display: flex !important;
            flex-direction: row !important;
            align-items: flex-start !important;
            gap: 20px !important;
            width: 100% !important;
            max-width: none !important;
        }

        .view-wide .profile-card {
            flex: 0 0 250px !important;
            width: 250px !important;
            max-width: 250px !important;
        }

        .view-wide .adopted-section {
            flex: 1 1 0 !important;
            width: auto !important;
            max-width: none !important;
            min-width: 0 !important;
        }

        .view-wide .welcome-section {
            max-width: none !important;
            width: 100% !important;
        }

        .view-profile .profile-content {
            align-items: stretch !important;
            height: calc(100vh - 270px) !important;
            min-height: 420px !important;
        }

        .view-profile .profile-card {
            overflow-y: auto !important;
        }

        .view-profile .adopted-section {
            overflow-y: auto !important;
            padding-right: 10px;
        }

        .view-profile .adopted-section::-webkit-scrollbar {
            width: 8px;
        }

        .view-profile .adopted-section::-webkit-scrollbar-thumb {
            background: #e8a860;
            border-radius: 8px;
        }

        @media (max-width: 700px) {
            .view-wide .profile-content {
                flex-direction: column !important;
            }

            .view-wide .profile-card,
            .view-wide .adopted-section {
                flex: none !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .view-profile .profile-content {
                height: auto !important;
            }

            .view-profile .profile-card,
            .view-profile .adopted-section {
                overflow-y: visible !important;
            }
        }

        /* Items that only the user profile has, inside the scrolling panel */
        .adopted-section .notify-section { max-width: none; margin: 0 0 20px; padding: 0; }
        .adopted-section .donations-title { margin-top: 28px; }
        .empty-state { text-align: center; padding: 24px 16px; }
        .adopt-link { display: inline-block; margin-top: 12px; padding: 10px 22px; background: #e8a860; color: #fff; border-radius: 30px; font-weight: 700; text-decoration: none; }
        .adopt-link:hover { background: #d48f4d; }
        .h2-paw { vertical-align: middle; }

        /* White welcome banner text, with the paws kept clear of the email */
        html body .profile-page .welcome-section { display: flex !important; align-items: center !important; gap: 24px !important; }
        html body .profile-page .welcome-section .welcome-paws { position: static !important; flex: 0 0 auto; margin: 0 !important; fill: #fff !important; color: #fff !important; filter: drop-shadow(0 2px 4px rgba(0,0,0,0.6)); }
        html body .profile-page .welcome-section > div { min-width: 0; margin: 0 !important; }
        html body .profile-page .welcome-section h1,
        html body .profile-page .welcome-section .email { color: #fff !important; text-shadow: 0 2px 6px rgba(0,0,0,0.75); overflow-wrap: anywhere; }
        html body .profile-page .welcome-section h1 { margin: 0 0 8px !important; line-height: 1.2 !important; }
        html body .profile-page .welcome-section .email { margin: 0 !important; opacity: 1 !important; }

        @media (max-width: 700px) {
            html body .profile-page .welcome-section { gap: 14px !important; }
            html body .profile-page .welcome-section .welcome-paws { width: 54px; height: 54px; }
        }
    </style>

<link rel="stylesheet" href="footer.css">
    <style>
        .notify-open { cursor: pointer; transition: background 0.2s ease, box-shadow 0.2s ease; }
        .notify-open:hover, .notify-open:focus { background: #fef3e7; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12); outline: none; }
        .notify-flash { margin: 0 0 12px; }
        .nm-overlay { display: none; position: fixed; inset: 0; z-index: 99999; align-items: center; justify-content: center; padding: 20px; background: rgba(0, 0, 0, 0.65); }
        .nm-overlay.active { display: flex; }
        .nm-card { position: relative; width: 100%; max-width: 560px; max-height: 92vh; overflow-y: auto; background: #fff; border-radius: 12px; padding: 30px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.35); }
        .nm-card h3 { color: #6b4935; font-size: 22px; margin: 0 28px 6px 0; }
        .nm-meta { display: block; color: #806f5a; font-size: 13px; margin-bottom: 14px; }
        .nm-body { background: #fffaec; border: 1px solid #eadfc4; border-radius: 6px; padding: 12px 14px; color: #333; font-size: 15px; white-space: pre-wrap; word-break: break-word; margin-bottom: 20px; }
        .nm-card label { display: block; margin-bottom: 6px; font-weight: 600; color: #444; }
        .nm-card textarea { width: 100%; min-height: 110px; resize: vertical; padding: 12px; border: 1px solid #ccc; border-radius: 6px; font-size: 15px; font-family: inherit; margin-bottom: 16px; }
        .nm-card textarea:focus { outline: none; border-color: #f3a05b; }
        .nm-send { background: #f3a05b; color: #fff; font-size: 16px; font-weight: bold; font-family: inherit; padding: 12px 24px; border: none; border-radius: 6px; cursor: pointer; }
        .nm-send:hover { background: #d48f4d; }
        .nm-close { position: absolute; top: 10px; right: 16px; background: none; border: none; font-size: 30px; color: #555; cursor: pointer; line-height: 1; }
        .nm-close:hover { color: #e6a765; }
    </style>
</head>

<body>

<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="paw" viewBox="0 0 64 64">
        <ellipse cx="13" cy="28" rx="6.5" ry="8" transform="rotate(-20 13 28)"/>
        <ellipse cx="26" cy="14" rx="7" ry="9" transform="rotate(-8 26 14)"/>
        <ellipse cx="42" cy="14" rx="7" ry="9" transform="rotate(8 42 14)"/>
        <ellipse cx="55" cy="28" rx="6.5" ry="8" transform="rotate(20 55 28)"/>
        <path d="M32 31c-9 0-17 8-17 15 0 6 5 9 10 9 3 0 5-1 7-1s4 1 7 1c5 0 10-3 10-9 0-7-8-15-17-15z"/>
    </symbol>
    <symbol id="paws" viewBox="0 0 90 90">
        <use href="#paw" x="0" y="2" width="50" height="50"/>
        <use href="#paw" x="38" y="38" width="50" height="50"/>
    </symbol>
</svg>


<?php if ($status === "success"): ?>
    <div class="donation-alert success" onclick="this.style.display='none'">
        Thank you! Your donation has been recorded.
    </div>
<?php elseif ($status === "error"): ?>
    <div class="donation-alert error" onclick="this.style.display='none'">
        <?php echo $errorDetail !== "" ? h($errorDetail) : "Sorry, we could not process your donation. Please check your details and try again."; ?>
    </div>
<?php endif; ?>

<nav class="navbar">

    <div class="logo">
        <a href="home.php">
            <img src="mainlogo/logo.png" alt="Supremo Furbabies">
        </a>
    </div>


    <ul class="nav-links">

        <li>
            <a href="home.php">Home</a>
        </li>

        <li class="dropdown">
            <a href="aboutus.php">About Us ▾</a>
            <ul class="dropdown-content">
                <li><a href="contactus.php">Contact Us</a></li>
                <li><a href="faqs.php">FAQs</a></li>
            </ul>
        </li>

        <li class="dropdown">
            <a href="ourfurbabies.php">Our Furbabies ▾</a>
            <ul class="dropdown-content">
                <li><a href="ourfurbabies.php#filters">Adopt &amp; Rescues</a></li>
                <li><a href="donate.php">Donate</a></li>
            </ul>
        </li>

        <li>
            <a href="getinvolved.php">Get Involved</a>
        </li>

        <li>
            <a href="latest.php">Latest</a>
        </li>

    </ul>


    <div class="nav-buttons">

        <a href="profile.php#notifications" class="nav-bell"
           title="<?php echo $bellCount > 0 ? 'You have ' . (int) $bellCount . ' new notification(s)' : 'Notifications'; ?>"
           aria-label="Notifications">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
            <?php if ($bellCount > 0): ?>
                <span class="nav-notify-badge"><?php echo $bellCount > 99 ? "99+" : (int) $bellCount; ?></span>
            <?php endif; ?>
        </a>

        <a href="profile.php" class="profile-pill" title="My Profile">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="7" r="4"></circle>
                <path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"></path>
            </svg>
            <span class="profile-nav-name"><?php echo h($navFirstName); ?></span>
        </a>

        <a href="donate.php" class="btn-donate">Donate</a>

    </div>

</nav>


<main class="profile-page view-wide view-profile">
<div class="page-wrap">


    <?php if ($DEBUG && !empty($dbWarnings)): ?>
        <div class="donation-alert error" style="position:static;transform:none;margin:10px auto;max-width:900px;text-align:left;">
            <strong>Database problems (debug mode):</strong>
            <ul style="margin:6px 0 0 18px;">
                <?php foreach ($dbWarnings as $w): ?><li><?php echo h($w); ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="welcome-section">

        <svg class="welcome-paws" width="90" height="90" viewBox="0 0 90 90"><use href="#paws"/></svg>

        <div>
            <h1>WELCOME, <?php echo h(strtoupper($navFirstName)); ?>!</h1>
            <p class="email">✉ <?php echo h($email); ?></p>
        </div>

    </section>


    <section class="profile-content">


        <div class="profile-card">

            <div class="profile-picture"><svg width="58" height="58" viewBox="0 0 90 90"><use href="#paws"/></svg></div>

            <h2>
                <?php echo h(str_replace("_", " ", trim($fullname) !== "" ? $fullname : $username)); ?>
            </h2>

            <p class="profile-email">✉ <?php echo h($email); ?></p>

            <div class="profile-divider"></div>

            <div class="profile-stat">
                <span class="stat-icon heart">♥</span>
                <div>
                    <small>Total Donated</small>
                    <strong>₱ <?php echo number_format($totalDonated, 2); ?></strong>
                </div>
            </div>

            <div class="profile-stat">
                <span class="stat-icon"><svg width="38" height="38" viewBox="0 0 90 90"><use href="#paws"/></svg></span>
                <div>
                    <small>Animals Adopted</small>
                    <strong><?php echo count($adopted); ?></strong>
                </div>
            </div>

            <a href="logout.php" class="logout-btn">⇥ Log Out</a>

        </div>


        <div class="adopted-section">

            <!-- Always rendered so the bell link (#notifications) has somewhere to land -->
            <section class="notify-section" id="notifications">
                <div class="notify-box">
                    <div class="notify-head">
                        <h2>
                            🔔 Notifications
                            <?php if ($bellCount > 0): ?>
                                <span class="notify-count"><?php echo (int) $bellCount; ?></span>
                            <?php endif; ?>
                        </h2>
                        <?php if ($bellCount > 0): ?>
                            <form action="profile.php" method="POST">
                                <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                                <input type="hidden" name="action" value="mark_read">
                                <button type="submit" class="notify-clear">Mark all as read</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if ($replyFlash !== null): ?>
                        <div class="admin-alert notify-flash <?php echo h($replyFlash[0]); ?>"><?php echo h($replyFlash[1]); ?></div>
                    <?php endif; ?>

                    <?php if ($bellCount === 0): ?>
                        <p class="empty-note">You're all caught up. No new notifications.</p>
                    <?php endif; ?>

                    <?php foreach ($messages as $m): ?>
                        <div class="notify-item message notify-open" tabindex="0" role="button" title="Click to read and reply"
                             data-subject="<?php echo h($m["subject"]); ?>"
                             data-body="<?php echo h($m["body"]); ?>"
                             data-date="<?php echo h(fmt_date($m["date"], "M d, Y g:i A")); ?>"
                             data-from="Message from admin">
                            <strong>✉ <?php echo h($m["subject"]); ?></strong>
                            <p><?php echo nl2br(h($m["body"])); ?></p>
                            <small>Message from admin · <?php echo h(fmt_date($m["date"], "M d, Y g:i A")); ?></small>
                        </div>
                    <?php endforeach; ?>

                    <?php foreach ($adoptNotes as $n): ?>
                        <div class="notify-item <?php echo h(strtolower($n["status"])); ?> notify-open" tabindex="0" role="button" title="Click to read and reply"
                             data-subject="<?php echo h("Your adoption request for " . $n["pet"] . " was " . strtolower($n["status"]) . "."); ?>"
                             data-body="<?php echo h(($n["message"] !== null && $n["message"] !== "") ? $n["message"] : "No additional message."); ?>"
                             data-date="<?php echo h($n["decided"] !== null ? fmt_date($n["decided"], "M d, Y g:i A") : ""); ?>"
                             data-from="Notification from admin">
                            <strong>
                                Your adoption request for <?php echo h($n["pet"]); ?>
                                was <?php echo h(strtolower($n["status"])); ?>.
                            </strong>
                            <?php if ($n["message"] !== null && $n["message"] !== ""): ?>
                                <p>Message from admin: <?php echo h($n["message"]); ?></p>
                            <?php endif; ?>
                            <?php if ($n["decided"] !== null): ?>
                                <small><?php echo h(fmt_date($n["decided"], "M d, Y g:i A")); ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>


            <h2><svg class="h2-paw" width="36" height="36" viewBox="0 0 90 90"><use href="#paws"/></svg> My Adopted Animals</h2>

            <?php if (empty($adopted)): ?>
                <div class="empty-state">
                    <p class="empty-note"><?php echo empty($formerPets) ? "You haven't adopted a furbaby yet." : "You don't have an adopted furbaby right now."; ?></p>
                    <a href="ourfurbabies.php#filters" class="adopt-link">Meet our furbabies</a>
                </div>
            <?php else: ?>
                <div class="animals-grid">
                    <?php foreach ($adopted as $a): ?>
                        <div class="animal-card">
                            <?php if ($a["image"] !== null && $a["image"] !== ""): ?>
                                <img src="<?php echo h($a["image"]); ?>" alt="<?php echo h($a["pet"]); ?>">
                            <?php endif; ?>
                            <h3><?php echo h($a["pet"]); ?></h3>
                            <p>🐾 <?php echo h($a["category"] !== null ? $a["category"] : "Furbaby"); ?></p>
                            <p>▣ Adopted on: <?php echo h(fmt_date($a["decided"])); ?></p>
                            <span class="adopted-tag">Adopted</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($formerPets)): ?>
                <h2 class="donations-title"><svg class="h2-paw" width="36" height="36" viewBox="0 0 90 90"><use href="#paws"/></svg> Once My Furbabies</h2>
                <div class="animals-grid">
                    <?php foreach ($formerPets as $a): ?>
                        <div class="animal-card former">
                            <?php if ($a["image"] !== null && $a["image"] !== ""): ?>
                                <img src="<?php echo h($a["image"]); ?>" alt="<?php echo h($a["pet"]); ?>">
                            <?php endif; ?>
                            <h3><?php echo h($a["pet"]); ?></h3>
                            <p>🐾 <?php echo h($a["category"] !== null ? $a["category"] : "Furbaby"); ?></p>
                            <p>▣ Adopted on: <?php echo h(fmt_date($a["decided"])); ?></p>
                            <p>↺ Listed for adoption again: <?php echo h(fmt_date($a["relisted"])); ?></p>
                            <span class="former-tag">Once your furbaby</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($pendingAdoptions)): ?>
                <p class="pending-note">
                    Waiting for approval:
                    <?php
                    $pendingNames = array();
                    foreach ($pendingAdoptions as $pa) {
                        $pendingNames[] = h($pa["pet"]);
                    }
                    echo implode(", ", $pendingNames);
                    ?>
                </p>
            <?php endif; ?>

            <h2 class="donations-title">♥ My Donations</h2>

            <?php if (empty($donations)): ?>
                <p class="empty-note">You haven't made a donation with this email yet.</p>
            <?php else: ?>
                <div class="donation-table-wrap">
                <table class="donation-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Type</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($donations as $d): ?>
                            <tr>
                                <td><?php echo h(fmt_date($d["date"])); ?></td>
                                <td>₱ <?php echo number_format($d["amount"], 2); ?></td>
                                <td><?php echo h($d["method"]); ?></td>
                                <td><?php echo $d["recurring"] !== null ? "Monthly" : "Give once"; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>

        </div>

    </section>

</div>
</main>


<footer class="main-footer">

    <div class="footer-container">

        <div class="footer-brand">

            <h2 class="footer-logo">
                Supremo <br>
                Furbabies
            </h2>

            <div class="social-links">
                <a href="https://www.facebook.com/profile.php?id=100063836844165">
                    <img src="footer/facebook.png" alt="Facebook">
                </a>
                <a href="https://www.instagram.com/gjprias/reels/">
                    <img src="footer/instagram.png" alt="Instagram">
                </a>
                <a href="https://www.tiktok.com/@supremo.babies8">
                    <img src="footer/tiktok.png" alt="TikTok">
                </a>
            </div>

        </div>


        <div class="footer-mailing">

            <h3>Mailing List</h3>

            <p>
                Join the family and be part of a compassionate effort
                to give every animal a second chance!
            </p>

            <form class="footer-subscribe" action="contactus.php#contact-form" method="get">
<input type="email" name="email" placeholder="Email Address" class="footer-input" required>
<button type="submit" class="footer-submit">Submit</button>
</form>

        </div>


        <div class="footer-links">
            <ul>
                <li><a href="faqs.php">FAQ</a></li>
                <li><a href="contactus.php#privacy-section">PRIVACY POLICY</a></li>
                <li><a href="#">TERMS &amp; CONDITIONS</a></li>
                <li><a href="#">SITE MAP</a></li>
                <li><a href="contactus.php">CONTACT US</a></li>
            </ul>
        </div>

    </div>

</footer>

<?php
$donateAction   = "profile.php";
$donateTriggers = ".btn-donate, .open-donate";
$donateCsrf     = $csrf;
include "donate_popup.php";
?>

<div class="nm-overlay" id="notifyModal">
    <div class="nm-card">
        <button type="button" class="nm-close" id="notifyClose" aria-label="Close">&times;</button>
        <h3 id="nmSubject"></h3>
        <span class="nm-meta" id="nmMeta"></span>
        <div class="nm-body" id="nmBody"></div>

        <form action="profile.php" method="POST">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="send_reply">
            <input type="hidden" name="reply_subject" id="nmReplySubject" value="">

            <label for="nmReply">Your Reply *</label>
            <textarea id="nmReply" name="reply_message" placeholder="Write your reply to the admin" maxlength="400" required></textarea>

            <button type="submit" class="nm-send">Send</button>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById("notifyModal");
    var subject = document.getElementById("nmSubject");
    var meta = document.getElementById("nmMeta");
    var body = document.getElementById("nmBody");
    var replySubject = document.getElementById("nmReplySubject");
    var reply = document.getElementById("nmReply");

    function openItem(item) {
        var date = item.getAttribute("data-date");
        subject.textContent = item.getAttribute("data-subject");
        meta.textContent = item.getAttribute("data-from") + (date ? " \u00b7 " + date : "");
        body.textContent = item.getAttribute("data-body");
        replySubject.value = item.getAttribute("data-subject");
        reply.value = "";
        modal.classList.add("active");
        reply.focus();
    }

    document.querySelectorAll(".notify-open").forEach(function (item) {
        item.addEventListener("click", function () { openItem(item); });
        item.addEventListener("keydown", function (e) {
            if (e.key === "Enter" || e.key === " ") {
                e.preventDefault();
                openItem(item);
            }
        });
    });

    document.getElementById("notifyClose").addEventListener("click", function () {
        modal.classList.remove("active");
    });

    modal.addEventListener("click", function (e) {
        if (e.target === modal) { modal.classList.remove("active"); }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") { modal.classList.remove("active"); }
    });
})();
</script>

<script src="mailing_list.js"></script>
</body>
</html>