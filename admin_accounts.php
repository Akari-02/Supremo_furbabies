<?php
session_start();

if (!isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true) {
    header("Location: login.php");
    exit();
}

$isAdmin = (isset($_SESSION["role"]) && $_SESSION["role"] === "admin")
        || (isset($_SESSION["is_admin"]) && $_SESSION["is_admin"] === true);

if (!$isAdmin) {
    header("Location: adminprofile.php");
    exit();
}

/* Throw exceptions on DB errors (both flags are needed on older PHP versions) */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8");
}

/* Safe date formatter: empty, NULL or invalid dates (e.g. 0000-00-00) show "-" */
function fmt_date($v, $format = "M d, Y") {
    if ($v === null || $v === "") {
        return "-";
    }
    $t = strtotime((string) $v);
    return $t === false ? "-" : date($format, $t);
}

/* prepare() that always throws when it fails, whatever the mysqli report mode is */
function prep($db, $sql) {
    $s = $db->prepare($sql);
    if (!$s) {
        throw new Exception("SQL error: " . $db->error);
    }
    return $s;
}

function db_connect() {
    $db = new mysqli("localhost", "root", "", "db_supremo");
    $db->set_charset("utf8");
    return $db;
}

function find_col($cols, $pattern) {
    foreach ($cols as $c) {
        if (preg_match($pattern, $c)) {
            return $c;
        }
    }
    return "";
}

function quote_col($c) {
    return "`" . str_replace("`", "", $c) . "`";
}

function thread_sort($a, $b) {
    $ta = $a["time"] ? (int) strtotime((string) $a["time"]) : 0;
    $tb = $b["time"] ? (int) strtotime((string) $b["time"]) : 0;
    if ($ta === $tb) {
        return $b["id"] - $a["id"];
    }
    return $tb - $ta;
}

function label($c) {
    $c = preg_replace('/([a-z])([A-Z])/', '$1 $2', $c);
    $c = str_replace(array("_", "-"), " ", $c);
    return ucwords($c);
}

$tables = array("sign_up" => "Users", "admins" => "Admins");
$table  = (isset($_GET["table"]) && isset($tables[$_GET["table"]])) ? $_GET["table"] : "sign_up";
$id     = isset($_GET["id"]) ? trim($_GET["id"]) : "";
$search = isset($_GET["q"]) ? trim($_GET["q"]) : "";
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

$username = isset($_SESSION["username"]) ? $_SESSION["username"] : "Admin";

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = md5(uniqid(mt_rand(), true));
}

$flash = isset($_SESSION["acct_flash"]) ? $_SESSION["acct_flash"] : null;
unset($_SESSION["acct_flash"]);

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reply_to"])) {
    $rTo      = trim((string) $_POST["reply_to"]);
    $rSubject = trim(isset($_POST["reply_subject"]) ? (string) $_POST["reply_subject"] : "");
    $rBody    = trim(isset($_POST["reply_message"]) ? (string) $_POST["reply_message"] : "");
    $rToken   = isset($_POST["csrf"]) ? (string) $_POST["csrf"] : "";

    $rError = "";
    if ($_SESSION["csrf"] !== $rToken) {
        $rError = "Your session expired. Please try again.";
    } elseif (!filter_var($rTo, FILTER_VALIDATE_EMAIL) || strlen($rTo) > 100) {
        $rError = "Please enter a valid email address.";
    } elseif ($rSubject === "" || strlen($rSubject) > 100) {
        $rError = "Please enter a subject (max 100 characters).";
    } elseif ($rBody === "" || strlen($rBody) > 500) {
        $rError = "Please enter a message (max 500 characters).";
    }

    if ($rError === "") {
        try {
            $rDb   = db_connect();
            $rStmt = $rDb->prepare("INSERT INTO admin_messages (recipientEmail, subject, messageBody, isRead) VALUES (?, ?, ?, 0)");
            $rStmt->bind_param("sss", $rTo, $rSubject, $rBody);
            $rStmt->execute();
            $rStmt->close();
            $rDb->close();
            $_SESSION["acct_flash"] = array("success", "Your message was sent to " . $rTo . ".");
        } catch (Exception $e) {
            error_log($e->getMessage());
            $_SESSION["acct_flash"] = array("error", "Sorry, we couldn't send your message. " . $e->getMessage());
        }
    } else {
        $_SESSION["acct_flash"] = array("error", $rError);
    }

    header("Location: admin_accounts.php?table=" . rawurlencode($table) . "&id=" . rawurlencode($id) . "#messages");
    exit();
}

$tableCounts = array("sign_up" => 0, "admins" => 0);
$visible     = array();
$pk          = "";
$emailCol    = "";
$nameCol     = "";
$accounts    = array();
$account     = null;
$loadError   = "";

$totalDonated = 0.0;
$donationCount = 0;
$adoptions = array();
$adopted   = array();
$formerPets = array();   /* pets this account once adopted that were later listed for adoption again */
$donations = array();
$thread    = array();
$applications = array();

try {
    $db = db_connect();

    foreach ($tableCounts as $t => $unused) {
        try {
            $res = $db->query("SELECT COUNT(*) FROM `" . $t . "`");
            $r = $res->fetch_row();
            $tableCounts[$t] = (int) $r[0];
            $res->close();
        } catch (Exception $e) {
            error_log($e->getMessage());
        }
    }

    $cols = array();
    $res = $db->query("SHOW COLUMNS FROM `" . $table . "`");
    while ($r = $res->fetch_assoc()) {
        $cols[] = $r["Field"];
        if ($r["Key"] === "PRI" && $pk === "") {
            $pk = $r["Field"];
        }
    }
    $res->close();

    foreach ($cols as $c) {
        if (!preg_match('/pass|pwd|secret|token|hash/i', $c)) {
            $visible[] = $c;
        }
    }

    $emailCol = find_col($visible, '/mail/i');
    $nameCol  = find_col($visible, '/user.?name|full.?name|^name$|first.?name|^user/i');
    if ($nameCol === "") {
        foreach ($visible as $c) {
            if ($c !== $pk && $c !== $emailCol) {
                $nameCol = $c;
                break;
            }
        }
    }
    if ($pk === "") {
        $pk = $emailCol !== "" ? $emailCol : (isset($visible[0]) ? $visible[0] : "");
    }

    if (empty($visible) || $pk === "") {
        $loadError = "Could not read the columns of the " . $table . " table.";
    } else {
        $selectList = implode(", ", array_map("quote_col", $visible));

        if ($id !== "") {
            $res = $db->query("SELECT " . $selectList . " FROM `" . $table . "` WHERE " . quote_col($pk) . " = '" . $db->real_escape_string($id) . "' LIMIT 1");
            $account = $res->fetch_assoc();
            $res->close();

            if ($account !== null && $emailCol !== "" && $account[$emailCol] !== null && $account[$emailCol] !== "") {
                $acctEmail = (string) $account[$emailCol];

                try {
                    $q = prep($db, "SELECT COALESCE(SUM(donationAmount), 0), COUNT(*) FROM `donateus_pop-up` WHERE emailAddress = ?");
                    $q->bind_param("s", $acctEmail);
                    $q->execute();
                    $sumVal = 0; $cntVal = 0;
                    $q->bind_result($sumVal, $cntVal);
                    $q->fetch();
                    $totalDonated  = (float) $sumVal;
                    $donationCount = (int) $cntVal;
                    $q->close();

                    $q = prep($db, 
                        "SELECT donationAmount, paymentMethod, donationDate, recurringID
                         FROM `donateus_pop-up` WHERE emailAddress = ?
                         ORDER BY `donteus_pop-up_Num` DESC LIMIT 20"
                    );
                    $q->bind_param("s", $acctEmail);
                    $q->execute();
                    $dAmt = 0; $dMethod = ""; $dDate = ""; $dRec = null;
                    $q->bind_result($dAmt, $dMethod, $dDate, $dRec);
                    while ($q->fetch()) {
                        $donations[] = array(
                            "amount" => (float) $dAmt, "method" => (string) $dMethod,
                            "date" => (string) $dDate, "recurring" => $dRec
                        );
                    }
                    $q->close();
                } catch (Exception $e) {
                    error_log($e->getMessage());
                }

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
                        "SELECT p.petToAdopt, p.requestStatus, p.decidedDate, f.petImage, f.petCategory, " . $relistSel . "
                         FROM petadoption_form p
                         LEFT JOIN furbabies f ON f.petName = p.petToAdopt
                         WHERE p.emailAddress = ?
                         ORDER BY p.petAdoption_Form DESC LIMIT 50"
                    );
                    $q->bind_param("s", $acctEmail);
                    $q->execute();
                    $aPet = ""; $aStatus = ""; $aDate = null; $aImg = null; $aCat = null; $aRel = null;
                    $q->bind_result($aPet, $aStatus, $aDate, $aImg, $aCat, $aRel);
                    while ($q->fetch()) {
                        $row = array(
                            "pet" => (string) $aPet, "status" => (string) $aStatus,
                            "decided" => $aDate, "image" => $aImg, "category" => $aCat,
                            "relisted" => $aRel
                        );
                        $adoptions[] = $row;
                        if ($aStatus === "Approved") {
                            if ($aRel !== null && $aRel !== "") {
                                $formerPets[] = $row;
                            } else {
                                $adopted[] = $row;
                            }
                        }
                    }
                    $q->close();
                } catch (Exception $e) {
                    error_log($e->getMessage());
                }

                try {
                    $createdSel = "NULL";
                    $colChk = $db->query("SHOW COLUMNS FROM contactus LIKE 'createdAt'");
                    if ($colChk) {
                        if ($colChk->num_rows > 0) {
                            $createdSel = "createdAt";
                        }
                        $colChk->close();
                    }

                    $q = prep($db, "SELECT contactUs_num, contactUsMessage, " . $createdSel . " FROM contactus WHERE emailAddress = ?");
                    $q->bind_param("s", $acctEmail);
                    $q->execute();
                    $tId = 0; $tText = ""; $tTime = null;
                    $q->bind_result($tId, $tText, $tTime);
                    while ($q->fetch()) {
                        $thread[] = array("from" => "user", "id" => (int) $tId, "subject" => "", "text" => (string) $tText, "time" => $tTime, "read" => 1);
                    }
                    $q->close();
                } catch (Exception $e) {
                    error_log($e->getMessage());
                }

                try {
                    $q = prep($db, "SELECT id, subject, messageBody, sentDate, isRead FROM admin_messages WHERE recipientEmail = ?");
                    $q->bind_param("s", $acctEmail);
                    $q->execute();
                    $mId = 0; $mSubject = ""; $mText = ""; $mTime = null; $mRead = 0;
                    $q->bind_result($mId, $mSubject, $mText, $mTime, $mRead);
                    while ($q->fetch()) {
                        $thread[] = array("from" => "admin", "id" => (int) $mId, "subject" => (string) $mSubject, "text" => (string) $mText, "time" => $mTime, "read" => (int) $mRead);
                    }
                    $q->close();
                } catch (Exception $e) {
                    error_log($e->getMessage());
                }

                usort($thread, "thread_sort");

                $appSources = array(
                    array("Volunteer", "volunteerregistration", "prefferedTask"),
                    array("Sponsor", "sponsorregistration", "monthlySponsorship"),
                    array("Job Application", "jobapplication", "prefferedPosition")
                );
                foreach ($appSources as $src) {
                    try {
                        $q = prep($db, "SELECT " . $src[2] . ", requestStatus, createdAt FROM " . $src[1] . " WHERE emailAddress = ? ORDER BY createdAt DESC");
                        $q->bind_param("s", $acctEmail);
                        $q->execute();
                        $apDetail = ""; $apStatus = ""; $apDate = null;
                        $q->bind_result($apDetail, $apStatus, $apDate);
                        while ($q->fetch()) {
                            $detail = (string) $apDetail;
                            if ($src[0] === "Sponsor") {
                                $detail = "₱ " . number_format((float) $apDetail, 2) . " / month";
                            }
                            $applications[] = array("type" => $src[0], "detail" => $detail, "status" => (string) $apStatus, "date" => $apDate);
                        }
                        $q->close();
                    } catch (Exception $e) {
                        error_log($e->getMessage());
                    }
                }
            }
        } else {
            $sql = "SELECT " . $selectList . " FROM `" . $table . "`";
            if ($search !== "") {
                $esc = $db->real_escape_string(addcslashes($search, "%_"));
                $parts = array();
                foreach ($visible as $c) {
                    $parts[] = quote_col($c) . " LIKE '%" . $esc . "%'";
                }
                $sql .= " WHERE " . implode(" OR ", $parts);
            }
            $sql .= " ORDER BY " . quote_col($pk) . " DESC LIMIT 200";
            $res = $db->query($sql);
            while ($r = $res->fetch_assoc()) {
                $accounts[] = $r;
            }
            $res->close();
        }
    }

    $db->close();
} catch (Exception $e) {
    error_log($e->getMessage());
    $loadError = $e->getMessage();
}

$showProfile = ($id !== "" && $account !== null);
$adminActive = "records";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Records - Supremo Furbabies</title>

    <link rel="stylesheet" href="profile-style.css">
    <link rel="stylesheet" href="adminprofile.css">
    <link rel="stylesheet" href="admin_terms.css">
    <link rel="stylesheet" href="admin_privacy_pop-up_style.css">
    <link rel="stylesheet" href="admin_footer.css">

    <style>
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

        .animal-card.former img { filter: grayscale(60%); opacity: 0.85; }
        .animal-card .former-tag { display: inline-block; margin-top: 4px; padding: 1px 10px; border-radius: 999px; background: #f1e3c4; color: #7a5a1e; font-size: 11px; font-weight: 700; }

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

        .view-wide .request-grid {
            display: grid !important;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)) !important;
            gap: 18px !important;
        }

        .view-wide .request-grid .request-card {
            width: auto !important;
            max-width: none !important;
            margin: 0 !important;
        }

        .view-records .profile-content {
            align-items: stretch !important;
            height: calc(100vh - 270px) !important;
            min-height: 420px !important;
        }

        .view-records .profile-card {
            overflow-y: auto !important;
        }

        .view-records .adopted-section {
            overflow-y: auto !important;
            padding-right: 10px;
        }

        .view-records .adopted-section::-webkit-scrollbar {
            width: 8px;
        }

        .view-records .adopted-section::-webkit-scrollbar-thumb {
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

            .view-records .profile-content {
                height: auto !important;
            }

            .view-records .profile-card,
            .view-records .adopted-section {
                overflow-y: visible !important;
            }
        }
    </style>
    <style>
        .acct-flash { margin: 0 0 14px; }
        .acct-reply { background: #fff; border: 1px solid #d9d0bb; border-radius: 8px; padding: 18px 20px; margin-bottom: 18px; }
        .acct-reply label { display: block; margin-bottom: 6px; font-weight: 600; color: #444; font-size: 15px; }
        .acct-reply input, .acct-reply textarea { width: 100%; padding: 11px; margin-bottom: 14px; border: 1px solid #ccc; border-radius: 6px; font-size: 15px; font-family: inherit; }
        .acct-reply textarea { min-height: 100px; resize: vertical; }
        .acct-reply input:focus, .acct-reply textarea:focus { outline: none; border-color: #f3a05b; }
        .acct-send { background: #f3a05b; color: #fff; font-size: 16px; font-weight: bold; font-family: inherit; padding: 11px 24px; border: none; border-radius: 6px; cursor: pointer; }
        .acct-send:hover { background: #d48f4d; }
        .thread { display: flex; flex-direction: column; gap: 10px; margin-bottom: 8px; }
        .thread-item { border: 1px solid #d9d0bb; border-left-width: 5px; border-radius: 8px; background: #fff; padding: 10px 14px; }
        .thread-item.from-user { border-left-color: #6b8fd6; }
        .thread-item.from-admin { border-left-color: #e8a860; background: #fffaec; }
        .thread-top { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; }
        .thread-top strong { color: #8a5238; font-size: 16px; }
        .thread-top small { color: #806f5a; font-size: 12px; }
        .thread-subject { font-weight: 700; color: #6b4935; font-size: 14px; margin-top: 4px; }
        .thread-item p { font-size: 15px; color: #333; margin-top: 4px; word-break: break-word; }
        .thread-item .badge { margin-top: 6px; font-size: 11px; padding: 1px 10px; }
    </style>
</head>

<body>

<?php include "admin_nav.php"; ?>


<main class="profile-page view-wide view-records">
<div class="page-wrap">

    <section class="welcome-section">
        <svg class="welcome-paws" width="90" height="90" viewBox="0 0 90 90"><use href="#paws"/></svg>
        <div>
            <h1><?php echo $showProfile ? "ACCOUNT PROFILE" : "RECORDS"; ?></h1>
            <p class="email">✉ All registered accounts · signed in as <?php echo h($username); ?></p>
        </div>
    </section>

    <?php if ($loadError !== ""): ?>
        <div class="admin-alert error">Could not load the accounts: <?php echo h($loadError); ?></div>
    <?php endif; ?>

    <?php if ($id !== "" && $account === null && $loadError === ""): ?>
        <div class="admin-alert error">That account was not found.</div>
    <?php endif; ?>

    <section class="profile-content">

        <div class="profile-card">

            <div class="profile-picture"><svg width="58" height="58" viewBox="0 0 90 90"><use href="#paws"/></svg></div>

            <?php if ($showProfile): ?>
                <h2><?php echo h($nameCol !== "" ? (string) $account[$nameCol] : "Account"); ?></h2>
                <p class="profile-email">✉ <?php echo h($emailCol !== "" ? (string) $account[$emailCol] : ""); ?></p>
                <span class="badge <?php echo $table === "admins" ? "approved" : "pending"; ?>"><?php echo h($tables[$table]); ?></span>
            <?php else: ?>
                <h2>Records</h2>
                <p class="profile-email">Browse every account</p>
            <?php endif; ?>

            <div class="profile-divider"></div>

            <?php if ($showProfile): ?>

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

                <div class="profile-stat">
                    <span class="stat-icon">✉</span>
                    <div>
                        <small>Messages</small>
                        <strong><?php echo count($thread); ?></strong>
                    </div>
                </div>

                <a href="admin_accounts.php?table=<?php echo h($table); ?>" class="logout-btn back-btn">← All accounts</a>

            <?php else: ?>

                <div class="filter-list">
                    <?php foreach ($tables as $t => $tLabel): ?>
                        <a class="filter-link <?php echo $table === $t ? "active" : ""; ?>" href="admin_accounts.php?table=<?php echo h($t); ?>">
                            <?php echo h($tLabel); ?> <span><?php echo $tableCounts[$t]; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

            <?php endif; ?>

            <a href="adminprofile.php" class="logout-btn back-btn">← Admin Profile</a>

        </div>


        <div class="adopted-section">

            <?php if ($showProfile): ?>

                <h2>Account Details</h2>

                <dl class="detail-list">
                    <?php foreach ($visible as $c): ?>
                        <dt><?php echo h(label($c)); ?></dt>
                        <dd><?php echo $account[$c] !== null && $account[$c] !== "" ? h((string) $account[$c]) : "-"; ?></dd>
                    <?php endforeach; ?>
                </dl>

                <?php $acctEmailOut = $emailCol !== "" ? (string) $account[$emailCol] : ""; ?>
                <h3 class="sub-title" id="messages">✉ Messages (<?php echo count($thread); ?>)</h3>

                <?php if ($flash !== null): ?>
                    <div class="admin-alert acct-flash <?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div>
                <?php endif; ?>

                <?php if ($acctEmailOut !== ""): ?>
                    <form class="acct-reply" action="admin_accounts.php?table=<?php echo h(rawurlencode($table)); ?>&amp;id=<?php echo h(rawurlencode($id)); ?>#messages" method="post">
                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                        <input type="hidden" name="reply_to" value="<?php echo h($acctEmailOut); ?>">

                        <label for="acctSubject">Subject *</label>
                        <input type="text" id="acctSubject" name="reply_subject" maxlength="100" value="Message from Supremo Furbabies" required>

                        <label for="acctMessage">Message *</label>
                        <textarea id="acctMessage" name="reply_message" placeholder="Write a message to this account" maxlength="500" required></textarea>

                        <button type="submit" class="acct-send">Send</button>
                    </form>
                <?php endif; ?>

                <?php if (empty($thread)): ?>
                    <p class="empty-note">No messages with this account yet.</p>
                <?php else: ?>
                    <div class="thread">
                        <?php foreach ($thread as $t): ?>
                            <div class="thread-item <?php echo $t["from"] === "admin" ? "from-admin" : "from-user"; ?>">
                                <div class="thread-top">
                                    <strong><?php echo $t["from"] === "admin" ? "Admin" : h($nameCol !== "" ? (string) $account[$nameCol] : "User"); ?></strong>
                                    <small><?php echo $t["time"] ? h(fmt_date($t["time"], "M d, Y g:i A")) : "-"; ?></small>
                                </div>
                                <?php if ($t["subject"] !== ""): ?>
                                    <div class="thread-subject"><?php echo h($t["subject"]); ?></div>
                                <?php endif; ?>
                                <p><?php echo nl2br(h($t["text"])); ?></p>
                                <?php if ($t["from"] === "admin"): ?>
                                    <span class="badge <?php echo $t["read"] ? "read" : "unread"; ?>"><?php echo $t["read"] ? "Read" : "Unread"; ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h3 class="sub-title">🐾 Adopted Animals</h3>
                <?php if (empty($adopted)): ?>
                    <p class="empty-note"><?php echo empty($formerPets) ? "No adopted animals yet." : "No adopted animals right now."; ?></p>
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
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($formerPets)): ?>
                    <h3 class="sub-title">🐾 Once Their Furbabies</h3>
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
                                <span class="former-tag">Former owner</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h3 class="sub-title">Adoption Requests</h3>
                <?php if (empty($adoptions)): ?>
                    <p class="empty-note">No adoption requests.</p>
                <?php else: ?>
                    <table class="mini-table">
                        <thead>
                            <tr><th>Pet</th><th>Status</th><th>Decided</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($adoptions as $a): ?>
                                <tr>
                                    <td><?php echo h($a["pet"]); ?></td>
                                    <td><span class="badge <?php echo h(strtolower($a["status"])); ?>"><?php echo h($a["status"]); ?></span></td>
                                    <td><?php echo h(fmt_date($a["decided"])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <h3 class="sub-title">♥ Donations (<?php echo $donationCount; ?>)</h3>
                <?php if (empty($donations)): ?>
                    <p class="empty-note">No donations with this email.</p>
                <?php else: ?>
                    <table class="mini-table">
                        <thead>
                            <tr><th>Date</th><th>Amount</th><th>Method</th><th>Type</th></tr>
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
                <?php endif; ?>

                <h3 class="sub-title">🤝 Get Involved (<?php echo count($applications); ?>)</h3>
                <?php if (empty($applications)): ?>
                    <p class="empty-note">No volunteer, sponsor or job applications with this email.</p>
                <?php else: ?>
                    <table class="mini-table">
                        <thead>
                            <tr><th>Type</th><th>Details</th><th>Status</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $ap): ?>
                                <tr>
                                    <td><?php echo h($ap["type"]); ?></td>
                                    <td><?php echo h($ap["detail"]); ?></td>
                                    <td><span class="badge <?php echo h(strtolower($ap["status"])); ?>"><?php echo h($ap["status"]); ?></span></td>
                                    <td><?php echo h(fmt_date($ap["date"])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

            <?php else: ?>

                <h2><?php echo h($tables[$table]); ?> Accounts</h2>

                <form class="msg-search" action="admin_accounts.php" method="GET">
                    <input type="hidden" name="table" value="<?php echo h($table); ?>">
                    <input type="text" name="q" maxlength="100" value="<?php echo h($search); ?>" placeholder="Search accounts">
                    <button type="submit" class="btn-send-msg">Search</button>
                    <?php if ($search !== ""): ?>
                        <a class="msg-clear" href="admin_accounts.php?table=<?php echo h($table); ?>">Clear</a>
                    <?php endif; ?>
                </form>

                <?php if (empty($accounts)): ?>
                    <p class="empty-note"><?php echo $search !== "" ? "No accounts match your search." : "No accounts found."; ?></p>
                <?php else: ?>
                    <div class="request-grid">
                        <?php foreach ($accounts as $a): ?>
                            <div class="request-card">
                                <div class="req-top">
                                    <div>
                                        <h3><?php echo h($nameCol !== "" ? (string) $a[$nameCol] : "Account"); ?></h3>
                                        <div class="req-email"><?php echo h($emailCol !== "" ? (string) $a[$emailCol] : ""); ?></div>
                                    </div>
                                    <span class="badge <?php echo $table === "admins" ? "approved" : "pending"; ?>">#<?php echo h((string) $a[$pk]); ?></span>
                                </div>
                                <div class="acct-actions">
                                    <a class="review-btn msg-reply" href="admin_accounts.php?table=<?php echo h($table); ?>&amp;id=<?php echo h(rawurlencode((string) $a[$pk])); ?>">View profile</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

        </div>

    </section>

</div>
</main>


<footer class="main-footer">

    <div class="footer-container">

        <div class="footer-brand">
            <h2 class="footer-logo">Supremo <br> Furbabies</h2>
            <div class="social-links">
                <a href="https://www.facebook.com/adminprofile.php?id=100063836844165"><img src="footer/facebook.png" alt="Facebook"></a>
                <a href="https://www.instagram.com/gjprias/reels/"><img src="footer/instagram.png" alt="Instagram"></a>
                <a href="https://www.tiktok.com/@supremo.babies8"><img src="footer/tiktok.png" alt="TikTok"></a>
            </div>
        </div>

        <div class="footer-mailing">
            <h3>Mailing List</h3>
            <p>Join the family and be part of a compassionate effort to give every animal a second chance!</p>
            <form class="footer-subscribe" action="admin_contact_us.php#contact-form" method="get">
                <input type="email" name="email" placeholder="Email Address" class="footer-input" required>
                <button type="submit" class="footer-submit">Submit</button>
            </form>
        </div>

        <div class="footer-links">
            <ul>
                <li><a href="admin_faqs.php">FAQ</a></li>
                <li><a href="admin_contact_us.php#privacy-section">PRIVACY POLICY</a></li>
                <li><a href="#" class="open-terms">TERMS &amp; CONDITIONS</a></li>
                <li><a href="#">SITE MAP</a></li>
                <li><a href="admin_contact_us.php">CONTACT US</a></li>
            </ul>
        </div>

    </div>

</footer>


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