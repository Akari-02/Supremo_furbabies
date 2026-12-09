<?php
session_start();

if (!isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true) {
    header("Location: login.php");
    exit();
}

$isAdmin = (isset($_SESSION["role"]) && $_SESSION["role"] === "admin")
        || (isset($_SESSION["is_admin"]) && $_SESSION["is_admin"] === true);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($v) {
    return htmlspecialchars($v, ENT_QUOTES, "UTF-8");
}

function app_radio($label, $options, $current) {
    $out = '<div class="af-field"><label class="af-label">' . h($label) . '</label><div class="af-options">';
    foreach ($options as $o) {
        $on = (strcasecmp(trim((string) $current), $o) === 0);
        $out .= '<label class="af-opt' . ($on ? ' on' : '') . '"><input type="radio" disabled' . ($on ? ' checked' : '') . '> ' . h($o) . '</label>';
    }
    return $out . '</div></div>';
}

function app_checks($label, $options, $csv) {
    $chosen = array();
    foreach (explode(",", (string) $csv) as $c) {
        $chosen[] = strtolower(trim($c));
    }
    $out = '<div class="af-field"><label class="af-label">' . h($label) . '</label><div class="af-options">';
    foreach ($options as $o) {
        $on = in_array(strtolower($o), $chosen, true);
        $out .= '<label class="af-opt' . ($on ? ' on' : '') . '"><input type="checkbox" disabled' . ($on ? ' checked' : '') . '> ' . h($o) . '</label>';
    }
    return $out . '</div></div>';
}

function app_text($label, $value, $multiline = false) {
    $value = ($value === null || $value === "") ? "-" : $value;
    $box = $multiline ? '<div class="af-box af-area">' . nl2br(h($value)) . '</div>' : '<div class="af-box">' . h($value) . '</div>';
    return '<div class="af-field"><label class="af-label">' . h($label) . '</label>' . $box . '</div>';
}

function db_connect() {
    $db = new mysqli("localhost", "root", "", "db_supremo");
    $db->set_charset("utf8");
    return $db;
}

function decide_adoption($id, $decision, $message) {
    $db = null;
    try {
        $db = db_connect();
        $db->autocommit(false);

        $sel = $db->prepare(
            "SELECT petToAdopt, emailAddress FROM petadoption_form
             WHERE petAdoption_Form = ? AND requestStatus = 'Pending'"
        );
        $sel->bind_param("i", $id);
        $sel->execute();
        $petName = ""; $applicantEmail = "";
        $sel->bind_result($petName, $applicantEmail);
        $found = $sel->fetch();
        $sel->close();

        if (!$found) {
            $db->rollback();
            $db->close();
            return array("error", "That request was not found or has already been decided.");
        }

        if ($decision === "approve") {
            $chk = $db->prepare("SELECT adoptionStatus FROM furbabies WHERE petName = ? FOR UPDATE");
            $chk->bind_param("s", $petName);
            $chk->execute();
            $petState = "";
            $chk->bind_result($petState);
            $petExists = $chk->fetch();
            $chk->close();

            if (!$petExists) {
                $db->rollback();
                $db->close();
                return array("error", "No furbaby named " . $petName . " was found in the furbabies table.");
            }
            if ($petState === "Adopted") {
                $db->rollback();
                $db->close();
                return array("error", $petName . " has already been adopted by someone else.");
            }
        }

        $newStatus = ($decision === "approve") ? "Approved" : "Declined";

        if ($message === "") {
            if ($decision === "approve") {
                $message = "Congratulations! Your adoption request for " . $petName . " has been approved. Welcome to the Supremo Furbabies family!";
            } else {
                $message = "Unfortunately we could not approve your adoption request at this time.";
            }
        }

        $upd = $db->prepare(
            "UPDATE petadoption_form
             SET requestStatus = ?, adminMessage = ?, decidedDate = NOW(), userSeen = 0
             WHERE petAdoption_Form = ? AND requestStatus = 'Pending'"
        );
        $upd->bind_param("ssi", $newStatus, $message, $id);
        $upd->execute();
        $upd->close();

        if ($decision === "approve") {
            $pet = $db->prepare(
                "UPDATE furbabies
                 SET adoptionStatus = 'Adopted', adoptedByEmail = ?, adoptedDate = CURDATE()
                 WHERE petName = ?"
            );
            $pet->bind_param("ss", $applicantEmail, $petName);
            $pet->execute();
            $pet->close();
        }

        $db->commit();
        $db->close();
        return array("success", "Request #" . $id . " " . strtolower($newStatus) . ". The adopter will see your message on their profile.");
    } catch (Exception $e) {
        if ($db !== null) {
            try { $db->rollback(); } catch (Exception $e2) { error_log($e2->getMessage()); }
        }
        error_log($e->getMessage());
        return array("error", "Database error: " . $e->getMessage());
    }
}

function decide_donation($id, $decision, $message) {
    try {
        $db = db_connect();

        $sel = $db->prepare(
            "SELECT donationAmount, paymentMethod FROM `donateus_pop-up`
             WHERE `donteus_pop-up_Num` = ? AND status = 'Pending'"
        );
        $sel->bind_param("i", $id);
        $sel->execute();
        $amt = 0; $meth = "";
        $sel->bind_result($amt, $meth);
        $found = $sel->fetch();
        $sel->close();

        if (!$found) {
            $db->close();
            return array("error", "That request was not found or has already been decided.");
        }

        $newStatus = ($decision === "approve") ? "Approved" : "Declined";

        if ($message === "") {
            if ($decision === "approve") {
                $message = "Your donation has been approved. Thank you for supporting Supremo Furbabies!";
            } else {
                $message = "Unfortunately we could not accept your donation at this time.";
            }
        }

        $upd = $db->prepare(
            "UPDATE `donateus_pop-up`
             SET status = ?, adminMessage = ?, decidedDate = NOW(), userSeen = 0
             WHERE `donteus_pop-up_Num` = ? AND status = 'Pending'"
        );
        $upd->bind_param("ssi", $newStatus, $message, $id);
        $upd->execute();
        $upd->close();

        $db->close();
        return array("success", "Donation #" . $id . " " . strtolower($newStatus) . ". The donor will see your message on their profile.");
    } catch (Exception $e) {
        error_log($e->getMessage());
        return array("error", "Database error: " . $e->getMessage());
    }
}

function reg_types() {
    return array(
        "jobs" => array(
            "table"      => "jobapplication",
            "idCol"      => "jobApplication_num",
            "title"      => "Job Applications",
            "noun"       => "Applications",
            "singular"   => "application",
            "person"     => "Applicant",
            "icon"       => "💼",
            "sub"        => "Review people who want to join",
            "toolText"   => "Accept or decline people who applied to join the Supremo Furbabies team.",
            "groupCol"   => "prefferedPosition",
            "groupLabel" => "Position",
            "groupStat"  => "Positions Applied For",
            "acceptMsg"  => "Congratulations! Your application for {group} has been accepted. Welcome to the Supremo Furbabies team!",
            "declineMsg" => "Thank you for applying. Unfortunately we could not accept your application at this time.",
            "cols"       => array(
                array("Preferred Position", "prefferedPosition", "text"),
                array("Work Schedule", "workSchedule", "text"),
                array("Why Join?", "whyJoin", "long"),
                array("Relevant Experience", "relevantExperiece", "long"),
                array("Previous Work Experience", "previousWorkExperience", "long")
            )
        ),
        "sponsors" => array(
            "table"      => "sponsorregistration",
            "idCol"      => "sponsorRegistration_Num",
            "title"      => "Sponsor Registrations",
            "noun"       => "Registrations",
            "singular"   => "registration",
            "person"     => "Sponsor",
            "icon"       => "🤝",
            "sub"        => "Review people who want to sponsor",
            "toolText"   => "Accept or decline sponsor registrations and message the sponsor.",
            "groupCol"   => "prefferedRescue",
            "groupLabel" => "Rescue",
            "groupStat"  => "Rescues Chosen",
            "acceptMsg"  => "Thank you! Your sponsor registration has been accepted. Welcome to the Supremo Furbabies family!",
            "declineMsg" => "Thank you for your interest. Unfortunately we could not accept your sponsor registration at this time.",
            "cols"       => array(
                array("Monthly Sponsorship", "monthlySponsorship", "money"),
                array("Donation Method", "donationMethod", "text"),
                array("Preferred Rescue", "prefferedRescue", "text"),
                array("Company Name", "companyName", "text"),
                array("Why Join?", "whyJoin", "long")
            )
        ),
        "volunteers" => array(
            "table"      => "volunteerregistration",
            "idCol"      => "volunteerRegistration_Num",
            "title"      => "Volunteer Registrations",
            "noun"       => "Registrations",
            "singular"   => "registration",
            "person"     => "Volunteer",
            "icon"       => "🙋",
            "sub"        => "Review people who want to volunteer",
            "toolText"   => "Accept or decline volunteer registrations and message the volunteer.",
            "groupCol"   => "prefferedTask",
            "groupLabel" => "Task",
            "groupStat"  => "Tasks Chosen",
            "acceptMsg"  => "Thank you for volunteering! Your registration has been accepted. Welcome to the Supremo Furbabies team!",
            "declineMsg" => "Thank you for your interest. Unfortunately we could not accept your volunteer registration at this time.",
            "cols"       => array(
                array("Preferred Task", "prefferedTask", "text"),
                array("Availability", "availability", "text"),
                array("Experience with Animals", "ExperienceWithAnimals", "long"),
                array("Emergency Contact", "emergencyContact", "text"),
                array("Why Join?", "whyJoin", "long")
            )
        )
    );
}

function reg_cell($col, $value, $bold) {
    $value = trim((string) $value);
    if ($value === "") {
        return "-";
    }
    if ($col[2] === "money") {
        return "₱ " . (is_numeric($value) ? number_format((float) $value, 2) : h($value));
    }
    if ($col[2] === "long") {
        return nl2br(h($value));
    }
    return $bold ? "<strong>" . h($value) . "</strong>" : h($value);
}

function ensure_reg_columns($db, $cfg) {
    $table = "`" . $cfg["table"] . "`";
    $have  = array();
    $exact = "";
    $loose = "";

    $res = $db->query("SHOW COLUMNS FROM " . $table);
    while ($r = $res->fetch_assoc()) {
        $f = $r["Field"];
        $have[] = strtolower($f);
        if ($exact === "" && preg_match('/^(created_?at|submitted_?at|date_?sent|date_?applied|application_?date|date_?submitted|date_?created)$/i', $f)) {
            $exact = $f;
        } elseif ($loose === "" && !preg_match('/decided/i', $f) && preg_match('/creat|submit|sent|applied|date|timestamp/i', $f)) {
            $loose = $f;
        }
    }
    $res->close();

    $dateCol = ($exact !== "") ? $exact : $loose;
    if ($dateCol === "") {
        try {
            $db->query("ALTER TABLE " . $table . " ADD COLUMN `createdAt` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            $dateCol = "createdAt";
        } catch (Exception $e) {
            error_log($e->getMessage());
        }
    }

    $add = array(
        "requestStatus" => "VARCHAR(20) NOT NULL DEFAULT 'Pending'",
        "adminMessage"  => "VARCHAR(500) NULL",
        "decidedDate"   => "DATETIME NULL"
    );
    foreach ($add as $col => $def) {
        if (!in_array(strtolower($col), $have, true)) {
            try {
                $db->query("ALTER TABLE " . $table . " ADD COLUMN `" . $col . "` " . $def);
            } catch (Exception $e) {
                error_log($e->getMessage());
            }
        }
    }

    return $dateCol;
}

function decide_reg($type, $id, $decision, $message) {
    $all = reg_types();
    if (!isset($all[$type])) {
        return array("error", "Unknown request type.");
    }
    $cfg   = $all[$type];
    $table = "`" . $cfg["table"] . "`";
    $idCol = "`" . $cfg["idCol"] . "`";

    try {
        $db = db_connect();
        ensure_reg_columns($db, $cfg);

        $sel = $db->prepare(
            "SELECT `" . $cfg["groupCol"] . "`, emailAddress FROM " . $table . "
             WHERE " . $idCol . " = ? AND requestStatus = 'Pending'"
        );
        $sel->bind_param("i", $id);
        $sel->execute();
        $groupVal = "";
        $applicantEmail = "";
        $sel->bind_result($groupVal, $applicantEmail);
        $found = $sel->fetch();
        $sel->close();

        if (!$found) {
            $db->close();
            return array("error", "That " . $cfg["singular"] . " was not found or has already been decided.");
        }

        $newStatus = ($decision === "approve") ? "Approved" : "Declined";

        if ($message === "") {
            $message = ($decision === "approve") ? $cfg["acceptMsg"] : $cfg["declineMsg"];
            $message = str_replace("{group}", ($groupVal !== null && $groupVal !== "") ? $groupVal : "the position", $message);
        }

        $upd = $db->prepare(
            "UPDATE " . $table . "
             SET requestStatus = ?, adminMessage = ?, decidedDate = NOW()
             WHERE " . $idCol . " = ? AND requestStatus = 'Pending'"
        );
        $upd->bind_param("ssi", $newStatus, $message, $id);
        $upd->execute();
        $upd->close();

        /* Send the message to the applicant's profile (Notifications box) */
        $subject = ($decision === "approve")
            ? $cfg["title"] . " - Accepted"
            : $cfg["title"] . " - Declined";
        try {
            $note = $db->prepare(
                "INSERT INTO admin_messages (recipientEmail, subject, messageBody, isRead) VALUES (?, ?, ?, 0)"
            );
            if ($note) {
                $note->bind_param("sss", $applicantEmail, $subject, $message);
                $note->execute();
                $note->close();
            }
        } catch (Exception $noteErr) {
            error_log($noteErr->getMessage());
        }

        $db->close();
        return array("success", ucfirst($cfg["singular"]) . " #" . $id . " " . ($decision === "approve" ? "accepted" : "declined") . ".");
    } catch (Exception $e) {
        error_log($e->getMessage());
        return array("error", "Database error: " . $e->getMessage());
    }
}

$username = isset($_SESSION["username"]) ? $_SESSION["username"] : "Admin";
$email    = isset($_SESSION["email"]) ? $_SESSION["email"] : "admin@gmail.com";

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = md5(uniqid(mt_rand(), true));
}

$regTypes = reg_types();
$view = "profile";
if (isset($_GET["view"])) {
    if ($_GET["view"] === "requests") {
        $view = "requests";
    } elseif ($_GET["view"] === "donations") {
        $view = "donations";
    } elseif (is_string($_GET["view"]) && isset($regTypes[$_GET["view"]])) {
        $view = $_GET["view"];
    }
}

$isReg  = isset($regTypes[$view]);
$regCfg = $isReg ? $regTypes[$view] : null;

$filters = array(
    "pending"  => "Pending",
    "approved" => "Approved",
    "declined" => "Declined",
    "all"      => ""
);
$filter = isset($_GET["filter"]) ? $_GET["filter"] : "pending";
if ($view === "donations") {
    if ($filter !== "location" && $filter !== "pending" && $filter !== "approved") {
        $filter = "all";
    }
} elseif ($isReg) {
    if ($filter !== "position" && !isset($filters[$filter])) {
        $filter = "pending";
    }
} elseif (!isset($filters[$filter])) {
    $filter = "pending";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $isAdmin) {
    $type = "adoption";
    if (isset($_POST["type"]) && $_POST["type"] === "donation") {
        $type = "donation";
    } elseif (isset($_POST["type"]) && is_string($_POST["type"]) && isset($regTypes[$_POST["type"]])) {
        $type = $_POST["type"];
    }
    $isRegPost  = isset($regTypes[$type]);
    $backView   = ($type === "donation") ? "donations" : ($isRegPost ? $type : "requests");
    if ($isRegPost) {
        $backFilter = (isset($_POST["filter"]) && ($_POST["filter"] === "position" || isset($filters[$_POST["filter"]]))) ? $_POST["filter"] : "pending";
    } elseif ($type === "donation") {
        $backFilter = (isset($_POST["filter"]) && ($_POST["filter"] === "location" || $_POST["filter"] === "pending" || $_POST["filter"] === "approved")) ? $_POST["filter"] : "all";
    } else {
        $backFilter = isset($_POST["filter"]) && isset($filters[$_POST["filter"]]) ? $_POST["filter"] : "pending";
    }
    $token      = isset($_POST["csrf"]) ? $_POST["csrf"] : "";
    $id         = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $decision   = isset($_POST["decision"]) ? $_POST["decision"] : "";
    $message    = trim(isset($_POST["message"]) ? $_POST["message"] : "");

    if ($token !== $_SESSION["csrf"] || $id <= 0 || ($decision !== "approve" && $decision !== "decline")) {
        $_SESSION["admin_flash"] = array("error", "Invalid request. Please try again.");
    } elseif (strlen($message) > 500) {
        $_SESSION["admin_flash"] = array("error", "The message is too long (max 500 characters).");
    } else {
        if ($isRegPost) {
            $_SESSION["admin_flash"] = decide_reg($type, $id, $decision, $message);
        } elseif ($type === "donation") {
            $_SESSION["admin_flash"] = decide_donation($id, $decision, $message);
        } else {
            $_SESSION["admin_flash"] = decide_adoption($id, $decision, $message);
        }
    }

    header("Location: adminprofile.php?view=" . $backView . "&filter=" . $backFilter);
    exit();
}

$flash = null;
if (isset($_SESSION["admin_flash"])) {
    $flash = $_SESSION["admin_flash"];
    unset($_SESSION["admin_flash"]);
}

$adoptCounts   = array("Pending" => 0, "Approved" => 0, "Declined" => 0);
$donCounts     = array("Pending" => 0, "Approved" => 0, "Declined" => 0);
$totalApproved = 0.00;
$messagesSent  = 0;
$regInfo       = array();
foreach ($regTypes as $rk => $rcfg0) {
    $regInfo[$rk] = array(
        "total"   => 0,
        "counts"  => array("Pending" => 0, "Approved" => 0, "Declined" => 0),
        "groups"  => 0,
        "dateCol" => ""
    );
}
$locationCol   = "";
$locationCount = 0;
$requests      = array();
$loadError     = "";

if ($isAdmin) { try {
    $db = db_connect();

    try {
        $res = $db->query("SELECT requestStatus, COUNT(*) FROM petadoption_form GROUP BY requestStatus");
        while ($r = $res->fetch_row()) {
            $adoptCounts[$r[0]] = (int) $r[1];
        }
        $res->close();
    } catch (Exception $e) {
        error_log($e->getMessage());
        if ($view === "requests") {
            $loadError = $e->getMessage();
        }
    }

    try {
        $res = $db->query("SELECT status, COUNT(*), COALESCE(SUM(donationAmount), 0) FROM `donateus_pop-up` GROUP BY status");
        while ($r = $res->fetch_row()) {
            $donCounts[$r[0]] = (int) $r[1];
            if ($r[0] === "Approved") {
                $totalApproved = (float) $r[2];
            }
        }
        $res->close();

        $res = $db->query("SHOW COLUMNS FROM `donateus_pop-up`");
        while ($r = $res->fetch_assoc()) {
            if ($locationCol === "" && preg_match('/location|place|branch|destination|where/i', $r["Field"])) {
                $locationCol = $r["Field"];
            }
        }
        $res->close();

        if ($locationCol !== "") {
            $lc = "`" . str_replace("`", "", $locationCol) . "`";
            $res = $db->query("SELECT COUNT(DISTINCT " . $lc . ") FROM `donateus_pop-up` WHERE " . $lc . " IS NOT NULL AND " . $lc . " <> ''");
            $r = $res->fetch_row();
            $locationCount = (int) $r[0];
            $res->close();
        }
    } catch (Exception $e) {
        error_log($e->getMessage());
        if ($view === "donations") {
            $loadError = $e->getMessage();
        }
    }

    try {
        $res = $db->query("SELECT COUNT(*) FROM contactus");
        $r = $res->fetch_row();
        $messagesSent = (int) $r[0];
        $res->close();
    } catch (Exception $e) {
        error_log($e->getMessage());
    }

    foreach ($regTypes as $rk => $rcfg) {
        try {
            $tbl = "`" . $rcfg["table"] . "`";

            $res = $db->query("SELECT COUNT(*) FROM " . $tbl);
            $r = $res->fetch_row();
            $regInfo[$rk]["total"] = (int) $r[0];
            $res->close();

            $regInfo[$rk]["dateCol"] = ensure_reg_columns($db, $rcfg);

            $res = $db->query("SELECT requestStatus, COUNT(*) FROM " . $tbl . " GROUP BY requestStatus");
            while ($r = $res->fetch_row()) {
                $regInfo[$rk]["counts"][$r[0]] = (int) $r[1];
            }
            $res->close();

            $gc = "`" . $rcfg["groupCol"] . "`";
            $res = $db->query("SELECT COUNT(DISTINCT " . $gc . ") FROM " . $tbl . " WHERE " . $gc . " IS NOT NULL AND " . $gc . " <> ''");
            $r = $res->fetch_row();
            $regInfo[$rk]["groups"] = (int) $r[0];
            $res->close();
        } catch (Exception $e) {
            error_log($e->getMessage());
            if ($view === $rk) {
                $loadError = $e->getMessage();
            }
        }
    }

    if ($isReg && $loadError === "") {
        $tbl   = "`" . $regCfg["table"] . "`";
        $idc   = "`" . $regCfg["idCol"] . "`";
        $order = ($filter === "position") ? "`" . $regCfg["groupCol"] . "` ASC, " . $idc . " DESC" : $idc . " DESC";
        $where = (isset($filters[$filter]) && $filters[$filter] !== "") ? " WHERE requestStatus = '" . $filters[$filter] . "'" : "";
        $res = $db->query("SELECT * FROM " . $tbl . $where . " ORDER BY " . $order . " LIMIT 200");
        $dateKey = strtolower($regInfo[$view]["dateCol"]);
        $groupKey = strtolower($regCfg["groupCol"]);
        while ($j = $res->fetch_assoc()) {
            $j = array_change_key_case($j, CASE_LOWER);
            $fields = array();
            foreach ($regCfg["cols"] as $c) {
                $ck = strtolower($c[1]);
                $fields[] = isset($j[$ck]) ? (string) $j[$ck] : "";
            }
            $requests[] = array(
                "id"      => (int) $j[strtolower($regCfg["idCol"])],
                "name"    => isset($j["fullname"]) ? (string) $j["fullname"] : "",
                "email"   => isset($j["emailaddress"]) ? (string) $j["emailaddress"] : "",
                "phone"   => isset($j["phonenumber"]) ? (string) $j["phonenumber"] : "",
                "fields"  => $fields,
                "group"   => isset($j[$groupKey]) ? trim((string) $j[$groupKey]) : "",
                "created" => ($dateKey !== "" && isset($j[$dateKey])) ? $j[$dateKey] : null,
                "status"  => isset($j["requeststatus"]) ? (string) $j["requeststatus"] : "Pending",
                "message" => isset($j["adminmessage"]) ? $j["adminmessage"] : null,
                "decided" => isset($j["decideddate"]) ? $j["decideddate"] : null
            );
        }
        $res->close();
    }

    if ($view === "requests" && $loadError === "") {
        $createdSel = "NULL";
        $chkCol = $db->query("SHOW COLUMNS FROM petadoption_form LIKE 'createdAt'");
        if ($chkCol->num_rows > 0) {
            $createdSel = "p.createdAt";
        }
        $chkCol->close();

        $sql = "SELECT p.petAdoption_Form, p.petToAdopt, p.firstName, p.lastName, p.emailAddress, p.phoneNumber,
                       p.residence, p.occupation, p.birthDate, p.businessName, p.socialMedia, p.status, p.adoptSupremo,
                       p.historyPets, p.petType, p.shelterAnimal, p.petDescription, p.houseMoving, p.whyAdopt, p.allergy,
                       p.requestStatus, p.adminMessage, p.decidedDate, f.petImage, " . $createdSel . " AS createdAt
                FROM petadoption_form p
                LEFT JOIN furbabies f ON f.petName = p.petToAdopt";
        if ($filters[$filter] !== "") {
            $sql .= " WHERE p.requestStatus = ?";
        }
        $sql .= " ORDER BY p.petAdoption_Form DESC LIMIT 100";

        $q = $db->prepare($sql);
        if ($filters[$filter] !== "") {
            $statusParam = $filters[$filter];
            $q->bind_param("s", $statusParam);
        }
        $q->execute();
        $rId = 0; $rPet = ""; $rFirst = ""; $rLast = ""; $rEmail = ""; $rPhone = "";
        $rResidence = ""; $rOccupation = null; $rBirth = ""; $rBusiness = ""; $rSocial = ""; $rCivil = "";
        $rHeard = ""; $rHistory = ""; $rType = ""; $rShelter = ""; $rPetDesc = ""; $rMoving = ""; $rWhy = ""; $rAllergy = "";
        $rStatus = ""; $rMessage = null; $rDecided = null; $rImage = null; $rCreated = null;
        $q->bind_result($rId, $rPet, $rFirst, $rLast, $rEmail, $rPhone,
                        $rResidence, $rOccupation, $rBirth, $rBusiness, $rSocial, $rCivil, $rHeard,
                        $rHistory, $rType, $rShelter, $rPetDesc, $rMoving, $rWhy, $rAllergy,
                        $rStatus, $rMessage, $rDecided, $rImage, $rCreated);
        while ($q->fetch()) {
            $requests[] = array(
                "id"          => (int) $rId,
                "pet"         => (string) $rPet,
                "name"        => trim($rFirst . " " . $rLast),
                "email"       => (string) $rEmail,
                "phone"       => (string) $rPhone,
                "residence"   => (string) $rResidence,
                "occupation"  => (string) $rOccupation,
                "birth"       => (string) $rBirth,
                "business"    => (string) $rBusiness,
                "social"      => (string) $rSocial,
                "civil"       => (string) $rCivil,
                "heard"       => (string) $rHeard,
                "history"     => (string) $rHistory,
                "petType"     => (string) $rType,
                "shelter"     => (string) $rShelter,
                "petDesc"     => (string) $rPetDesc,
                "moving"      => (string) $rMoving,
                "why"         => (string) $rWhy,
                "allergy"     => (string) $rAllergy,
                "status"      => (string) $rStatus,
                "message"     => $rMessage,
                "decided"     => $rDecided,
                "image"       => $rImage,
                "created"     => $rCreated
            );
        }
        $q->close();
    }

    if ($view === "donations" && $loadError === "") {
        $locSelect = "";
        $order     = "`donteus_pop-up_Num` ASC";
        if ($locationCol !== "") {
            $lc = "`" . str_replace("`", "", $locationCol) . "`";
            $locSelect = ", " . $lc . " AS donation_location";
            if ($filter === "location") {
                $order = $lc . " ASC, `donteus_pop-up_Num` ASC";
            }
        }
        $sql = "SELECT `donteus_pop-up_Num` AS id, firstName, lastName, emailAddress, donationAmount, currency,
                       paymentMethod, donationDate, recurringID, status, adminMessage, decidedDate" . $locSelect . "
                FROM `donateus_pop-up`" . ($filter === "pending" ? " WHERE status = 'Pending'" : ($filter === "approved" ? " WHERE status = 'Approved'" : "")) . "
                ORDER BY " . $order . " LIMIT 200";
        $res = $db->query($sql);
        while ($d = $res->fetch_assoc()) {
            $loc = isset($d["donation_location"]) ? trim((string) $d["donation_location"]) : "";
            $requests[] = array(
                "id"        => (int) $d["id"],
                "name"      => trim($d["firstName"] . " " . $d["lastName"]),
                "email"     => (string) $d["emailAddress"],
                "amount"    => (float) $d["donationAmount"],
                "currency"  => (string) $d["currency"],
                "method"    => (string) $d["paymentMethod"],
                "date"      => (string) $d["donationDate"],
                "recurring" => $d["recurringID"],
                "status"    => (string) $d["status"],
                "message"   => $d["adminMessage"],
                "decided"   => $d["decidedDate"],
                "location"  => $loc !== "" ? $loc : "Not specified"
            );
        }
        $res->close();
    }

    $db->close();
} catch (Exception $e) {
    error_log($e->getMessage());
    $loadError = $e->getMessage();
} }

$counts         = ($view === "donations") ? $donCounts : ($isReg ? $regInfo[$view]["counts"] : $adoptCounts);
$pendingAdopt   = $adoptCounts["Pending"];
$pendingDonate  = $donCounts["Pending"];

$pageTitle = "Admin Profile";
$pageHeading = "";
if ($view === "requests") {
    $pageTitle   = "Admin - Adoption Requests";
    $pageHeading = "ADOPTION REQUESTS";
} elseif ($view === "donations") {
    $pageTitle   = "Admin - Donations";
    $pageHeading = "DONATIONS";
} elseif ($isReg) {
    $pageTitle   = "Admin - " . $regCfg["title"];
    $pageHeading = strtoupper($regCfg["title"]);
}

$adminActive = $view === "profile" ? "profile" : $view;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($pageTitle); ?> - Supremo Furbabies</title>

    <link rel="stylesheet" href="profile-style.css">
    <link rel="stylesheet" href="adminprofile.css">
    <link rel="stylesheet" href="admin_terms.css">
    <link rel="stylesheet" href="admin_privacy_pop-up_style.css">
    <link rel="stylesheet" href="admin_footer.css">

    <style>
        <?php if ($view === "profile"): ?>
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
        <?php endif; ?>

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

        .donation-table .d-name {
            font-weight: 700;
            color: #8a5238;
            font-size: 15px;
        }

        .donation-table .d-email {
            font-size: 12px;
            color: #806f5a;
            word-break: break-all;
        }

        .donation-table .d-amount {
            font-weight: 700;
            color: #000;
            white-space: nowrap;
        }

        .donation-table .d-sub {
            font-size: 12px;
            color: #806f5a;
        }

        .donation-table .d-date {
            white-space: nowrap;
        }

        .donation-table .d-msg textarea {
            width: 100%;
            min-width: 200px;
            min-height: 64px;
            resize: vertical;
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 13px;
            font-family: inherit;
        }

        .donation-table .d-msg textarea:focus {
            outline: none;
            border-color: #e8a860;
        }

        .donation-table .d-actions form {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .donation-table .d-actions .btn-approve,
        .donation-table .d-actions .btn-decline {
            flex: none;
            white-space: nowrap;
            padding: 8px 14px;
        }

        .donation-table .d-decided {
            font-size: 13px;
            color: #555;
            max-width: 260px;
            word-break: break-word;
        }

        .job-table .job-text {
            min-width: 220px;
            max-width: 320px;
            overflow-wrap: anywhere;
            font-size: 13px;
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

        .donation-table .d-pet img {
            width: 56px;
            height: 56px;
            object-fit: cover;
            border-radius: 8px;
            display: block;
            margin-bottom: 4px;
        }

        .donation-table .d-app {
            min-width: 200px;
        }

        .donation-table .d-app .app-details {
            margin-top: 0;
        }

        .donation-table .view-app-btn {
            background: #fffaec;
            border: 1px solid #e8a860;
            color: #6b4935;
            border-radius: 6px;
            padding: 7px 12px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .donation-table .view-app-btn:hover {
            background: #e8a860;
            color: #fff;
        }

        .app-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 10000;
            background: rgba(0, 0, 0, 0.6);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .app-modal.open {
            display: flex;
        }

        .app-modal-box {
            position: relative;
            background: #fff;
            width: 100%;
            max-width: 640px;
            max-height: 92vh;
            overflow-y: auto;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            color: #333;
        }

        .app-modal-box h2 {
            text-align: center;
            color: #333;
            margin-bottom: 6px;
        }

        .app-modal-close {
            position: absolute;
            top: 12px;
            right: 14px;
            background: none;
            border: none;
            font-size: 22px;
            cursor: pointer;
            color: #6b4935;
        }

        .af-meta {
            text-align: center;
            font-size: 13px;
            color: #806f5a;
            margin-bottom: 14px;
        }

        .af-field {
            margin-top: 14px;
        }

        .af-label {
            display: block;
            font-weight: bold;
            color: #444;
            font-size: 14px;
        }

        .af-box {
            margin-top: 6px;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            background: #f7f7f7;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .af-area {
            min-height: 90px;
        }

        .af-options {
            display: flex;
            flex-wrap: wrap;
            gap: 6px 18px;
            margin-top: 6px;
        }

        .af-opt {
            font-size: 14px;
            color: #888;
        }

        .af-opt.on {
            color: #333;
            font-weight: 700;
        }
        /* White welcome banner text (same as the user profile), paws kept clear of the email */
        html body .profile-page .welcome-section { display: flex !important; align-items: center !important; gap: 24px !important; }
        html body .profile-page .welcome-section .welcome-paws { position: static !important; flex: 0 0 auto; margin: 0 !important; fill: #fff !important; color: #fff !important; filter: drop-shadow(0 2px 4px rgba(0,0,0,0.6)); }
        html body .profile-page .welcome-section > div { min-width: 0; margin: 0 !important; }
        html body .profile-page .welcome-section h1,
        html body .profile-page .welcome-section .email { color: #fff !important; text-shadow: 0 2px 6px rgba(0,0,0,0.75); overflow-wrap: anywhere; }
        html body .profile-page .welcome-section h1 { margin: 0 0 8px !important; line-height: 1.2 !important; }
        html body .profile-page .welcome-section .email { margin: 0 !important; opacity: 1 !important; }

        html body .profile-page:not(.view-profile) .welcome-section .welcome-paws { fill: #000 !important; color: #000 !important; filter: none; }
        html body .profile-page:not(.view-profile) .welcome-section h1,
        html body .profile-page:not(.view-profile) .welcome-section .email { color: #000 !important; text-shadow: none; }

        @media (max-width: 700px) {
            html body .profile-page .welcome-section { gap: 14px !important; }
            html body .profile-page .welcome-section .welcome-paws { width: 54px; height: 54px; }
        }
    </style>
</head>

<body>

<?php include "admin_nav.php"; ?>


<main class="profile-page view-wide<?php echo ($view === 'profile' && $isAdmin) ? ' view-profile' : ''; ?>">
<div class="page-wrap">

<?php if ($view === "profile" || !$isAdmin): ?>

    <section class="welcome-section">
        <svg class="welcome-paws" width="90" height="90" viewBox="0 0 90 90"><use href="#paws"/></svg>
        <div>
            <h1>WELCOME, <?php echo h(strtoupper($username)); ?>!</h1>
            <p class="email">✉ <?php echo h($email); ?><?php if ($isAdmin) { echo " · Administrator"; } ?></p>
        </div>
    </section>

<?php else: ?>

    <section class="welcome-section">
        <svg class="welcome-paws" width="90" height="90" viewBox="0 0 90 90"><use href="#paws"/></svg>
        <div>
            <h1><?php echo h($pageHeading); ?></h1>
            <p class="email">✉ <?php echo h($email); ?> · Administrator</p>
        </div>
    </section>

<?php endif; ?>

    <?php if ($flash !== null): ?>
        <div class="admin-alert <?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div>
    <?php endif; ?>

    <?php if ($loadError !== "" && $view !== "profile"): ?>
        <div class="admin-alert error">
            Could not load the <?php echo $view === "donations" ? "donations" : ($isReg ? strtolower($regCfg["title"]) : "requests"); ?>: <?php echo h($loadError); ?><br>
            <?php if (!$isReg): ?>
            <small>If it mentions an unknown column or table, run <b><?php echo $view === "donations" ? "admin_setup.sql" : "adoption_setup.sql"; ?></b> in phpMyAdmin first.</small>
            <?php else: ?>
            <small>Check that the <b><?php echo h($regCfg["table"]); ?></b> table exists and that your database user is allowed to alter it (the accept / decline columns are added automatically).</small>
            <?php endif; ?>
        </div>
    <?php endif; ?>


<?php if (!$isAdmin): ?>

    <section class="full-card">
        <h2>🔒 Admin access only</h2>
        <p class="empty-note">This area is for administrators. Your account is not marked as an admin, so the requests are hidden.</p>
    </section>

<?php elseif ($view === "profile"): ?>

    <section class="profile-content">

        <div class="profile-card">

            <div class="profile-picture"><svg width="58" height="58" viewBox="0 0 90 90"><use href="#paws"/></svg></div>

            <h2><?php echo h($username); ?></h2>
            <p class="profile-email">✉ <?php echo h($email); ?></p>

            <div class="profile-divider"></div>

            <div class="profile-stat">
                <span class="stat-icon"><svg width="38" height="38" viewBox="0 0 90 90"><use href="#paws"/></svg></span>
                <div>
                    <small>Pending Adoptions</small>
                    <strong><?php echo $pendingAdopt; ?></strong>
                </div>
            </div>

            <div class="profile-stat">
                <span class="stat-icon heart">♥</span>
                <div>
                    <small>Approved Adoptions</small>
                    <strong><?php echo $adoptCounts["Approved"]; ?></strong>
                </div>
            </div>

            <div class="profile-stat">
                <span class="stat-icon heart">♥</span>
                <div>
                    <small>Total Approved Donations</small>
                    <strong>₱ <?php echo number_format($totalApproved, 2); ?></strong>
                </div>
            </div>

            <div class="profile-stat">
                <span class="stat-icon heart">✉</span>
                <div>
                    <small>Messages Received</small>
                    <strong><?php echo $messagesSent; ?></strong>
                </div>
            </div>

            <?php foreach ($regTypes as $rk => $rcfg): ?>
            <div class="profile-stat">
                <span class="stat-icon heart"><?php echo $rcfg["icon"]; ?></span>
                <div>
                    <small><?php echo h($rcfg["title"]); ?></small>
                    <strong><?php echo $regInfo[$rk]["total"]; ?></strong>
                </div>
            </div>
            <?php endforeach; ?>

            <a href="logout.php" class="logout-btn">⇥ Log Out</a>

        </div>

        <div class="adopted-section">

            <h2>Admin Tools</h2>

            <div class="animals-grid">

                <a class="tool-card" href="adminprofile.php?view=requests&amp;filter=pending">
                    <div class="tool-icon">🐾</div>
                    <h3>Adoption Requests</h3>
                    <p>Approve or decline adoption applications and message the adopter.</p>
                    <span class="tool-count"><?php echo $pendingAdopt; ?> pending</span>
                </a>

                <a class="tool-card" href="adminprofile.php?view=donations&amp;filter=all">
                    <div class="tool-icon">♥</div>
                    <h3>Donations</h3>
                    <p>Approve or decline donations and message the donor.</p>
                    <span class="tool-count"><?php echo $pendingDonate; ?> pending</span>
                </a>

                <?php foreach ($regTypes as $rk => $rcfg): ?>
                <a class="tool-card" href="adminprofile.php?view=<?php echo h($rk); ?>&amp;filter=pending">
                    <div class="tool-icon"><?php echo $rcfg["icon"]; ?></div>
                    <h3><?php echo h($rcfg["title"]); ?></h3>
                    <p><?php echo h($rcfg["toolText"]); ?></p>
                    <span class="tool-count"><?php echo $regInfo[$rk]["counts"]["Pending"]; ?> pending</span>
                </a>

                <?php endforeach; ?>
                <a class="tool-card" href="admin_accounts.php">
                    <div class="tool-icon">☰</div>
                    <h3>Records</h3>
                    <p>See all accounts and open their profiles.</p>
                    <span class="tool-count">View accounts</span>
                </a>

                <a class="tool-card" href="admin_messages.php">
                    <div class="tool-icon">✉</div>
                    <h3>Message</h3>
                    <p>Read the messages people sent through the Contact Us form.</p>
                    <span class="tool-count"><?php echo $messagesSent; ?> received</span>
                </a>

            </div>

        </div>

    </section>


<?php else: ?>

    <section class="profile-content">

        <div class="profile-card">

            <div class="profile-picture"><svg width="58" height="58" viewBox="0 0 90 90"><use href="#paws"/></svg></div>
            <?php if ($view === "donations"): ?>
                <h2>Donations</h2>
                <p class="profile-email">Review and respond to donors</p>
            <?php elseif ($isReg): ?>
                <h2><?php echo h($regCfg["title"]); ?></h2>
                <p class="profile-email"><?php echo h($regCfg["sub"]); ?></p>
            <?php else: ?>
                <h2>Adoption Requests</h2>
                <p class="profile-email">Review and respond to adopters</p>
            <?php endif; ?>

            <div class="profile-divider"></div>

            <?php if ($isReg): ?>
            <div class="filter-list">
                <?php
                $regTabs = array(
                    "pending"  => array("Pending", "Pending"),
                    "approved" => array("Accepted", "Approved"),
                    "declined" => array("Declined", "Declined")
                );
                foreach ($regTabs as $fk => $tab):
                ?>
                <a class="filter-link <?php echo $filter === $fk ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=<?php echo $fk; ?>">
                    <?php echo $tab[0]; ?> <span><?php echo $regInfo[$view]["counts"][$tab[1]]; ?></span>
                </a>
                <?php endforeach; ?>
                <a class="filter-link <?php echo $filter === "all" ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=all">
                    All <?php echo h($regCfg["noun"]); ?> <span><?php echo $regInfo[$view]["total"]; ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "position" ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=position">
                    <?php echo h($regCfg["groupLabel"]); ?> <span><?php echo $regInfo[$view]["groups"]; ?></span>
                </a>
            </div>
            <?php elseif ($view === "donations"): ?>
            <div class="filter-list">
                <a class="filter-link <?php echo $filter === "pending" ? "active" : ""; ?>" href="adminprofile.php?view=donations&amp;filter=pending">
                    Pending <span><?php echo $donCounts["Pending"]; ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "approved" ? "active" : ""; ?>" href="adminprofile.php?view=donations&amp;filter=approved">
                    Accepted <span><?php echo $donCounts["Approved"]; ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "all" ? "active" : ""; ?>" href="adminprofile.php?view=donations&amp;filter=all">
                    All Donations <span><?php echo array_sum($donCounts); ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "location" ? "active" : ""; ?>" href="adminprofile.php?view=donations&amp;filter=location">
                    Location <span><?php echo $locationCount; ?></span>
                </a>
            </div>
            <?php else: ?>
            <div class="filter-list">
                <a class="filter-link <?php echo $filter === "pending" ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=pending">
                    Pending <span><?php echo $counts["Pending"]; ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "approved" ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=approved">
                    Approved <span><?php echo $counts["Approved"]; ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "declined" ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=declined">
                    Declined <span><?php echo $counts["Declined"]; ?></span>
                </a>
                <a class="filter-link <?php echo $filter === "all" ? "active" : ""; ?>" href="adminprofile.php?view=<?php echo h($view); ?>&amp;filter=all">
                    All requests <span><?php echo array_sum($counts); ?></span>
                </a>
            </div>
            <?php endif; ?>

            <div class="profile-divider"></div>

            <?php if ($isReg): ?>
                <div class="profile-stat">
                    <span class="stat-icon heart"><?php echo $regCfg["icon"]; ?></span>
                    <div>
                        <small>Total <?php echo h($regCfg["noun"]); ?></small>
                        <strong><?php echo $regInfo[$view]["total"]; ?></strong>
                    </div>
                </div>
                <div class="profile-stat">
                    <span class="stat-icon"><svg width="38" height="38" viewBox="0 0 90 90"><use href="#paws"/></svg></span>
                    <div>
                        <small><?php echo h($regCfg["groupStat"]); ?></small>
                        <strong><?php echo $regInfo[$view]["groups"]; ?></strong>
                    </div>
                </div>
            <?php elseif ($view === "donations"): ?>
                <div class="profile-stat">
                    <span class="stat-icon heart">♥</span>
                    <div>
                        <small>Total Approved</small>
                        <strong>₱ <?php echo number_format($totalApproved, 2); ?></strong>
                    </div>
                </div>
            <?php else: ?>
                <div class="profile-stat">
                    <span class="stat-icon heart">♥</span>
                    <div>
                        <small>Approved Adoptions</small>
                        <strong><?php echo $counts["Approved"]; ?></strong>
                    </div>
                </div>
            <?php endif; ?>

            <div class="profile-stat">
                <span class="stat-icon"><svg width="38" height="38" viewBox="0 0 90 90"><use href="#paws"/></svg></span>
                <div>
                    <small>Waiting for Review</small>
                    <strong><?php echo $counts["Pending"]; ?></strong>
                </div>
            </div>

            <?php
            $navBtns = array(
                "requests"  => array("🐾 Adoption Requests", "adminprofile.php?view=requests&amp;filter=pending"),
                "donations" => array("♥ Donations", "adminprofile.php?view=donations&amp;filter=all")
            );
            foreach ($regTypes as $rk => $rcfg) {
                $navBtns[$rk] = array($rcfg["icon"] . " " . $rcfg["title"], "adminprofile.php?view=" . $rk . "&amp;filter=pending");
            }
            foreach ($navBtns as $nk => $nb) {
                if ($nk !== $view) {
                    echo '<a href="' . $nb[1] . '" class="logout-btn back-btn">' . h($nb[0]) . '</a>' . "\n";
                }
            }
            ?>
            <a href="adminprofile.php" class="logout-btn back-btn">← Admin Profile</a>

        </div>

        <div class="adopted-section">

            <h2><svg class="h2-paw" width="36" height="36" viewBox="0 0 90 90"><use href="#paws"/></svg> <?php
                if ($isReg) {
                    if ($filter === "position") { echo h($regCfg["title"]) . " by " . h($regCfg["groupLabel"]); }
                    elseif ($filter === "all") { echo "All " . h($regCfg["title"]); }
                    elseif ($filter === "approved") { echo "Accepted " . h($regCfg["noun"]); }
                    else { echo h($filters[$filter]) . " " . h($regCfg["noun"]); }
                } elseif ($view === "donations") {
                    echo $filter === "location" ? "Donations by Location" : ($filter === "pending" ? "Pending Donations" : ($filter === "approved" ? "Accepted Donations" : "All Donations"));
                } elseif ($filter === "all") { echo "All Requests"; }
                else { echo h($filters[$filter]) . " Requests"; }
            ?></h2>

            <?php if (empty($requests)): ?>
                <p class="empty-note"><?php
                    echo $view === "donations" ? "No donations to show here."
                       : ($isReg ? "No " . strtolower($regCfg["title"]) . " to show here." : "No requests to show here.");
                ?></p>

            <?php elseif ($isReg): ?>

            <?php
            $regGroups = array();
            foreach ($requests as $r) {
                $gname = ($r["group"] !== "") ? $r["group"] : "Not specified";
                $gk = ($filter === "position") ? "g:" . $gname : "all";
                $regGroups[$gk][] = $r;
            }
            $colCount = count($regCfg["cols"]);
            $ctype0   = $regCfg["cols"][0][2];
            $tdc0     = ($ctype0 === "long") ? "job-text" : (($ctype0 === "money") ? "d-amount" : "");
            foreach ($regGroups as $gKey => $gRows):
            ?>
            <?php if ($filter === "position"): ?>
                <h3 class="sub-title"><?php echo $regCfg["icon"]; ?> <?php echo h($gRows[0]["group"] !== "" ? $gRows[0]["group"] : "Not specified"); ?> (<?php echo count($gRows); ?>)</h3>
            <?php endif; ?>

            <div class="donation-table-wrap">
                <table class="donation-table job-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th><?php echo h($regCfg["person"]); ?></th>
                            <th>Phone</th>
                            <th><?php echo h($regCfg["cols"][0][0]); ?></th>
                            <th>Date Sent</th>
                            <th>Status</th>
                            <?php for ($ci = 1; $ci < $colCount; $ci++): ?>
                            <th><?php echo h($regCfg["cols"][$ci][0]); ?></th>
                            <?php endfor; ?>
                            <th>Message to <?php echo h(strtolower($regCfg["person"])); ?></th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($gRows as $r):
                        $isPending   = ($r["status"] === "Pending");
                        $sent        = ($r["created"] !== null && $r["created"] !== "") ? strtotime($r["created"]) : false;
                        $statusLabel = ($r["status"] === "Approved") ? "Accepted" : $r["status"];
                    ?>
                        <tr>
                            <td>#<?php echo (int) $r["id"]; ?></td>
                            <td>
                                <div class="d-name"><?php echo h($r["name"]); ?></div>
                                <div class="d-email"><?php echo h($r["email"]); ?></div>
                            </td>
                            <td class="d-date">☎ <?php echo h($r["phone"]); ?></td>
                            <td<?php echo $tdc0 !== "" ? ' class="' . $tdc0 . '"' : ""; ?>><?php echo reg_cell($regCfg["cols"][0], $r["fields"][0], true); ?></td>
                            <td class="d-date">
                                <?php if ($sent): ?>
                                    <?php echo h(date("M d, Y", $sent)); ?>
                                    <div class="d-sub"><?php echo h(date("g:i A", $sent)); ?></div>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?php echo h(strtolower($r["status"])); ?>"><?php echo h($statusLabel); ?></span></td>
                            <?php for ($ci = 1; $ci < $colCount; $ci++):
                                $ctype = $regCfg["cols"][$ci][2];
                                $tdc   = ($ctype === "long") ? "job-text" : (($ctype === "money") ? "d-amount" : "");
                            ?>
                            <td<?php echo $tdc !== "" ? ' class="' . $tdc . '"' : ""; ?>><?php echo reg_cell($regCfg["cols"][$ci], $r["fields"][$ci], false); ?></td>
                            <?php endfor; ?>

                            <?php if ($isPending): ?>

                                <td class="d-msg">
                                    <textarea name="message" form="reg-form-<?php echo (int) $r["id"]; ?>" maxlength="500"
                                              placeholder="Optional - a default message is saved if left empty"></textarea>
                                </td>

                                <td class="d-actions">
                                    <form id="reg-form-<?php echo (int) $r["id"]; ?>" action="adminprofile.php" method="POST">
                                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                                        <input type="hidden" name="type" value="<?php echo h($view); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int) $r["id"]; ?>">
                                        <input type="hidden" name="filter" value="<?php echo h($filter); ?>">

                                        <button type="submit" name="decision" value="approve" class="btn-approve"
                                                onclick="return confirm('Accept this <?php echo h($regCfg["singular"]); ?>?');">✓ Accept</button>
                                        <button type="submit" name="decision" value="decline" class="btn-decline"
                                                onclick="return confirm('Decline this <?php echo h($regCfg["singular"]); ?>?');">✕ Decline</button>
                                    </form>
                                </td>

                            <?php else: ?>

                                <td>
                                    <div class="d-decided">
                                        <?php echo ($r["message"] !== null && $r["message"] !== "") ? h($r["message"]) : "-"; ?>
                                    </div>
                                </td>

                                <td>
                                    <?php if ($r["decided"] !== null && $r["decided"] !== ""): ?>
                                        <div class="d-sub">Decided on<br><?php echo h(date("M d, Y g:i A", strtotime($r["decided"]))); ?></div>
                                    <?php else: ?>
                                        <div class="d-sub">-</div>
                                    <?php endif; ?>
                                </td>

                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>

            <?php elseif ($view === "donations"): ?>

            <?php if ($filter === "location" && $locationCol === ""): ?>
                <p class="empty-note">No location field was found in the donations table, so donations can't be grouped by location yet.</p>
            <?php endif; ?>
            <?php
            $groups = array();
            foreach ($requests as $r) {
                $key = ($filter === "location") ? "loc:" . $r["location"] : "all";
                $groups[$key][] = $r;
            }
            foreach ($groups as $gKey => $gRows):
            ?>
            <?php if ($filter === "location"): ?>
                <h3 class="sub-title">📍 <?php echo h($gRows[0]["location"]); ?> (<?php echo count($gRows); ?>)</h3>
            <?php endif; ?>

            <div class="donation-table-wrap">
                <table class="donation-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Donor</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <?php if ($locationCol !== ""): ?><th>Location</th><?php endif; ?>
                            <th>Date Sent</th>
                            <th>Status</th>
                            <th>Message to donor</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($gRows as $r):
                        $isPending = ($r["status"] === "Pending");
                        $sent = strtotime($r["date"]);
                    ?>
                        <tr>
                            <td>#<?php echo (int) $r["id"]; ?></td>

                            <td>
                                <div class="d-name"><?php echo h($r["name"]); ?></div>
                                <div class="d-email"><?php echo h($r["email"]); ?></div>
                            </td>

                            <td class="d-amount"><?php echo h($r["currency"]); ?> <?php echo number_format($r["amount"], 2); ?></td>

                            <td>
                                <?php echo h($r["method"]); ?>
                                <div class="d-sub"><?php echo $r["recurring"] !== null ? "Monthly" : "Give once"; ?></div>
                            </td>

                            <?php if ($locationCol !== ""): ?>
                                <td><?php echo h($r["location"]); ?></td>
                            <?php endif; ?>

                            <td class="d-date"><?php echo $sent ? h(date("M d, Y", $sent)) : "-"; ?></td>

                            <td><span class="badge <?php echo h(strtolower($r["status"])); ?>"><?php echo h($r["status"]); ?></span></td>

                            <?php if ($isPending): ?>

                                <td class="d-msg">
                                    <textarea name="message" form="don-form-<?php echo (int) $r["id"]; ?>" maxlength="500"
                                              placeholder="Optional - a default message is sent if left empty"></textarea>
                                </td>

                                <td class="d-actions">
                                    <form id="don-form-<?php echo (int) $r["id"]; ?>" action="adminprofile.php" method="POST">
                                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                                        <input type="hidden" name="type" value="donation">
                                        <input type="hidden" name="id" value="<?php echo (int) $r["id"]; ?>">
                                        <input type="hidden" name="filter" value="<?php echo h($filter); ?>">

                                        <button type="submit" name="decision" value="approve" class="btn-approve">✓ Approve</button>
                                        <button type="submit" name="decision" value="decline" class="btn-decline"
                                                onclick="return confirm('Decline this donation request?');">✕ Decline</button>
                                    </form>
                                </td>

                            <?php else: ?>

                                <td>
                                    <div class="d-decided">
                                        <?php if ($r["message"] !== null && $r["message"] !== ""): ?>
                                            <?php echo h($r["message"]); ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td>
                                    <?php if ($r["decided"] !== null): ?>
                                        <div class="d-sub">Decided on<br><?php echo h(date("M d, Y g:i A", strtotime($r["decided"]))); ?></div>
                                    <?php else: ?>
                                        <div class="d-sub">-</div>
                                    <?php endif; ?>
                                </td>

                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>

            <?php else: ?>

            <div class="donation-table-wrap">
                <table class="donation-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Applicant</th>
                            <th>Pet</th>
                            <th>Contact</th>
                            <th>Date Sent</th>
                            <th>Living with</th>
                            <th>Status</th>
                            <th>Application</th>
                            <th>Message to adopter</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($requests as $r):
                        $isPending = ($r["status"] === "Pending");
                    ?>
                        <tr>
                            <td>#<?php echo (int) $r["id"]; ?></td>

                            <td>
                                <div class="d-name"><?php echo h($r["name"]); ?></div>
                                <div class="d-email"><?php echo h($r["email"]); ?></div>
                            </td>

                            <td class="d-pet">
                                <?php if ($r["image"] !== null && $r["image"] !== ""): ?>
                                    <img src="<?php echo h($r["image"]); ?>" alt="<?php echo h($r["pet"]); ?>">
                                <?php endif; ?>
                                <strong>🐾 <?php echo h($r["pet"]); ?></strong>
                            </td>

                            <td>
                                ☎ <?php echo h($r["phone"]); ?>
                                <div class="d-sub">⌂ <?php echo h($r["residence"]); ?></div>
                            </td>

                            <td class="d-date">
                                <?php if ($r["created"] !== null && $r["created"] !== ""): ?>
                                    <?php echo h(date("M d, Y", strtotime($r["created"]))); ?>
                                    <div class="d-sub"><?php echo h(date("g:i A", strtotime($r["created"]))); ?></div>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <td><?php echo h($r["why"]); ?></td>

                            <td><span class="badge <?php echo h(strtolower($r["status"])); ?>"><?php echo h($r["status"]); ?></span></td>

                            <td class="d-app">
                                <button type="button" class="view-app-btn" data-target="app-modal-<?php echo (int) $r["id"]; ?>">📄 View full application</button>
                            </td>

                            <?php if ($isPending): ?>

                                <td class="d-msg">
                                    <textarea name="message" form="adopt-form-<?php echo (int) $r["id"]; ?>" maxlength="500"
                                              placeholder="Optional - a default message is sent if left empty"></textarea>
                                </td>

                                <td class="d-actions">
                                    <form id="adopt-form-<?php echo (int) $r["id"]; ?>" action="adminprofile.php" method="POST">
                                        <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                                        <input type="hidden" name="type" value="adoption">
                                        <input type="hidden" name="id" value="<?php echo (int) $r["id"]; ?>">
                                        <input type="hidden" name="filter" value="<?php echo h($filter); ?>">

                                        <button type="submit" name="decision" value="approve" class="btn-approve"
                                                onclick="return confirm('Approve this adoption? The pet will be marked as Adopted.');">✓ Approve</button>
                                        <button type="submit" name="decision" value="decline" class="btn-decline"
                                                onclick="return confirm('Decline this adoption request?');">✕ Decline</button>
                                    </form>
                                </td>

                            <?php else: ?>

                                <td>
                                    <div class="d-decided">
                                        <?php echo ($r["message"] !== null && $r["message"] !== "") ? h($r["message"]) : "-"; ?>
                                    </div>
                                </td>

                                <td>
                                    <?php if ($r["decided"] !== null): ?>
                                        <div class="d-sub">Decided on<br><?php echo h(date("M d, Y g:i A", strtotime($r["decided"]))); ?></div>
                                    <?php else: ?>
                                        <div class="d-sub">-</div>
                                    <?php endif; ?>
                                </td>

                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php foreach ($requests as $r): ?>
            <div class="app-modal" id="app-modal-<?php echo (int) $r["id"]; ?>">
                <div class="app-modal-box">
                    <button type="button" class="app-modal-close" aria-label="Close">✕</button>

                    <h2>Pet Adoption Registration Form</h2>
                    <p class="af-meta">
                        Request #<?php echo (int) $r["id"]; ?> ·
                        <span class="badge <?php echo h(strtolower($r["status"])); ?>"><?php echo h($r["status"]); ?></span>
                        <?php if ($r["created"] !== null && $r["created"] !== ""): ?>
                            · Sent <?php echo h(date("M d, Y g:i A", strtotime($r["created"]))); ?>
                        <?php endif; ?>
                    </p>

                    <div class="af-form">
                        <?php
                        echo app_text("Name of the pet you want to adopt *", $r["pet"]);
                        echo app_text("Your Name *", $r["name"]);
                        echo app_text("Phone number *", $r["phone"]);
                        echo app_text("Email Address *", $r["email"]);
                        echo app_text("Type of Residence *", $r["residence"]);
                        echo app_text("Occupation", $r["occupation"]);
                        echo app_text("Birth Date *", $r["birth"] !== "" ? date("M d, Y", strtotime($r["birth"])) : "");
                        echo app_text("Company/Business Name *", $r["business"]);
                        echo app_text("Social Media Link *", $r["social"]);
                        echo app_radio("Status *", array("Single", "Married", "Others"), $r["civil"]);
                        echo app_checks("What prompted you to adopt from Supremo Furbabies? *", array("Friends", "Website", "Social Media", "Others"), $r["heard"]);
                        echo app_radio("Have you adopted from Supremo Furbabies before? *", array("Yes", "No"), $r["history"]);
                        echo app_radio("What are you looking to adopt? *", array("Cat", "Dog", "Both", "Not Decided"), $r["petType"]);
                        echo app_radio("Are you applying to adopt a specific shelter animal? *", array("Yes", "No"), $r["shelter"]);
                        echo app_text("Describe your ideal pet, including its sex, age, appearance, temperament, etc. *", $r["petDesc"], true);
                        echo app_text("What will happen to your pet if you move? *", $r["moving"], true);
                        echo app_checks("Who lives in your household? *", array("Living Alone", "Spouse", "Parents", "Children Above 18", "Children Below 18", "Relatives", "Room Mate(s)"), $r["why"]);
                        echo app_radio("Are any members of your household allergic to animals? *", array("Yes", "No"), $r["allergy"]);
                        ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </section>

<?php endif; ?>

</div>
</main>


<footer class="main-footer">

    <div class="footer-container">

        <div class="footer-brand">
            <h2 class="footer-logo">Supremo <br> Furbabies</h2>
            <div class="social-links">
                <a href="https://www.facebook.com/profile.php?id=100063836844165"><img src="footer/facebook.png" alt="Facebook"></a>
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

<script>
(function () {
    var openBtns = document.querySelectorAll(".view-app-btn");
    if (!openBtns.length) { return; }

    function closeAll() {
        document.querySelectorAll(".app-modal.open").forEach(function (m) { m.classList.remove("open"); });
    }

    openBtns.forEach(function (btn) {
        btn.addEventListener("click", function () {
            var m = document.getElementById(btn.getAttribute("data-target"));
            if (m) { m.classList.add("open"); }
        });
    });

    document.querySelectorAll(".app-modal").forEach(function (m) {
        m.addEventListener("click", function (e) {
            if (e.target === m || e.target.classList.contains("app-modal-close")) {
                m.classList.remove("open");
            }
        });
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") { closeAll(); }
    });
})();
</script>

</body>
</html>