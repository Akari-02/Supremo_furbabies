<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ---------- Is the visitor an admin? (only admins get the add / delete controls) ---------- */
$isAdmin = (isset($_SESSION["role"]) && $_SESSION["role"] === "admin")
        || (isset($_SESSION["is_admin"]) && $_SESSION["is_admin"] === true);

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = md5(uniqid(mt_rand(), true));
}

/* ---------- Add a pet ---------- */
function add_pet() {
    $name     = trim(isset($_POST["petName"]) ? $_POST["petName"] : "");
    $category = isset($_POST["petCategory"]) ? $_POST["petCategory"] : "";
    $age      = trim(isset($_POST["petAge"]) ? $_POST["petAge"] : "");
    $gender   = isset($_POST["petGender"]) ? $_POST["petGender"] : "";

    if ($name === "" || strlen($name) > 50) {
        return array("error", "Please enter the pet's name (max 50 characters).");
    }
    if ($category !== "Dog" && $category !== "Cat") {
        return array("error", "Please choose Dog or Cat.");
    }
    if ($age === "" || strlen($age) > 40) {
        return array("error", "Please enter the pet's age, e.g. 5 weeks old (max 40 characters).");
    }
    if ($gender !== "Male" && $gender !== "Female") {
        return array("error", "Please choose Male or Female.");
    }

    if (!isset($_FILES["petImage"]) || $_FILES["petImage"]["error"] !== UPLOAD_ERR_OK) {
        return array("error", "Please choose a picture of the pet.");
    }
    $file = $_FILES["petImage"];
    if ($file["size"] > 5 * 1024 * 1024) {
        return array("error", "The picture is too big (max 5 MB).");
    }

    $imgInfo = @getimagesize($file["tmp_name"]);
    $types = array(IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_GIF => "gif");
    if (defined("IMAGETYPE_WEBP")) {
        $types[IMAGETYPE_WEBP] = "webp";
    }
    if ($imgInfo === false || !isset($types[$imgInfo[2]])) {
        return array("error", "The picture must be a JPG, PNG, GIF or WEBP image.");
    }

    $dir = dirname(__FILE__) . "/pet-images";
    $fileName = "";
    $saved = false;

    try {
        $db = new mysqli("localhost", "root", "", "db_supremo");
        $db->set_charset("utf8");

        // Pet names are used to match adoption requests, so they must be unique
        $chk = $db->prepare("SELECT COUNT(*) FROM furbabies WHERE LOWER(petName) = LOWER(?)");
        $chk->bind_param("s", $name);
        $chk->execute();
        $exists = 0;
        $chk->bind_result($exists);
        $chk->fetch();
        $chk->close();

        if ($exists > 0) {
            $db->close();
            return array("error", "A pet named " . $name . " already exists. Please use a different name.");
        }

        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $db->close();
            return array("error", "Could not create the pet-images folder. Check the folder permissions.");
        }

        $fileName = "pet_" . md5(uniqid(mt_rand(), true)) . "." . $types[$imgInfo[2]];
        if (!move_uploaded_file($file["tmp_name"], $dir . "/" . $fileName)) {
            $db->close();
            return array("error", "Could not save the picture. Check the pet-images folder permissions.");
        }
        $saved = true;

        $imagePath = "pet-images/" . $fileName;
        $petInfo   = $age . " | " . $gender;

        $ins = $db->prepare("INSERT INTO furbabies (petName, petCategory, petImage, petInfo) VALUES (?, ?, ?, ?)");
        $ins->bind_param("ssss", $name, $category, $imagePath, $petInfo);
        $ins->execute();
        $ins->close();
        $db->close();

        return array("success", $name . " was added to the list.");
    } catch (Exception $e) {
        if ($saved && $fileName !== "" && file_exists($dir . "/" . $fileName)) {
            unlink($dir . "/" . $fileName);
        }
        error_log($e->getMessage());
        return array("error", "Database error: " . $e->getMessage());
    }
}

/* ---------- Delete a pet ---------- */
function delete_pet($id) {
    if ($id <= 0) {
        return array("error", "Invalid request. Please try again.");
    }

    try {
        $db = new mysqli("localhost", "root", "", "db_supremo");
        $db->set_charset("utf8");

        $sel = $db->prepare("SELECT petName, petImage FROM furbabies WHERE furbaby_Num = ?");
        $sel->bind_param("i", $id);
        $sel->execute();
        $name = ""; $image = "";
        $sel->bind_result($name, $image);
        $found = $sel->fetch();
        $sel->close();

        if (!$found) {
            $db->close();
            return array("error", "That pet was not found. It may already have been deleted.");
        }

        // Don't delete a pet that still has adoption requests waiting for a decision
        $chk = $db->prepare("SELECT COUNT(*) FROM petadoption_form WHERE petToAdopt = ? AND requestStatus = 'Pending'");
        $chk->bind_param("s", $name);
        $chk->execute();
        $pending = 0;
        $chk->bind_result($pending);
        $chk->fetch();
        $chk->close();

        if ($pending > 0) {
            $db->close();
            return array("error", $name . " still has " . $pending . " pending adoption request(s). Approve or decline them first.");
        }

        $del = $db->prepare("DELETE FROM furbabies WHERE furbaby_Num = ?");
        $del->bind_param("i", $id);
        $del->execute();
        $del->close();
        $db->close();

        // Remove the picture too, but only if it is one we uploaded
        if (strpos($image, "pet-images/") === 0) {
            $path = dirname(__FILE__) . "/pet-images/" . basename($image);
            if (is_file($path)) {
                unlink($path);
            }
        }

        return array("success", $name . " was deleted.");
    } catch (Exception $e) {
        error_log($e->getMessage());
        return array("error", "Database error: " . $e->getMessage());
    }
}

/* ---------- Put an adopted pet back on the adoption list ---------- */
function relist_pet($id) {
    if ($id <= 0) {
        return array("error", "Invalid request. Please try again.");
    }

    try {
        $db = new mysqli("localhost", "root", "", "db_supremo");
        $db->set_charset("utf8");

        $sel = $db->prepare("SELECT petName, adoptionStatus FROM furbabies WHERE furbaby_Num = ?");
        $sel->bind_param("i", $id);
        $sel->execute();
        $name = ""; $state = "";
        $sel->bind_result($name, $state);
        $found = $sel->fetch();
        $sel->close();

        if (!$found) {
            $db->close();
            return array("error", "That pet was not found.");
        }
        if ($state !== "Adopted") {
            $db->close();
            return array("error", $name . " is already available for adoption.");
        }

        /* Remember that this person was once the owner (shown in their profile) */
        $col = $db->query("SHOW COLUMNS FROM petadoption_form LIKE 'relistedDate'");
        $hasCol = ($col && $col->num_rows > 0);
        if ($col) { $col->close(); }
        if (!$hasCol) {
            $db->query("ALTER TABLE petadoption_form ADD COLUMN relistedDate datetime NULL DEFAULT NULL");
        }
        $mark = $db->prepare(
            "UPDATE petadoption_form p
             JOIN furbabies f ON f.petName = p.petToAdopt AND f.adoptedByEmail = p.emailAddress
             SET p.relistedDate = NOW()
             WHERE f.furbaby_Num = ? AND p.requestStatus = 'Approved' AND p.relistedDate IS NULL"
        );
        $mark->bind_param("i", $id);
        $mark->execute();
        $mark->close();

        $upd = $db->prepare(
            "UPDATE furbabies
             SET adoptionStatus = 'Available', adoptedByEmail = NULL, adoptedDate = NULL
             WHERE furbaby_Num = ? AND adoptionStatus = 'Adopted'"
        );
        $upd->bind_param("i", $id);
        $upd->execute();
        $upd->close();
        $db->close();

        return array("success", $name . " is listed for adoption again.");
    } catch (Exception $e) {
        error_log($e->getMessage());
        return array("error", "Database error: " . $e->getMessage());
    }
}

/* ---------- Handle add / delete requests (admins only) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["pet_action"])) {
    $petAction = $_POST["pet_action"];
    $result    = array("error", "Invalid request. Please try again.");

    if (!$isAdmin) {
        $result = array("error", "Admin access only.");
    } elseif (!isset($_POST["csrf"]) || $_POST["csrf"] !== $_SESSION["csrf"]) {
        $result = array("error", "Invalid request. Please try again.");
    } elseif ($petAction === "add") {
        $result = add_pet();
    } elseif ($petAction === "delete") {
        $result = delete_pet(isset($_POST["pet_id"]) ? (int) $_POST["pet_id"] : 0);
    } elseif ($petAction === "relist") {
        $result = relist_pet(isset($_POST["pet_id"]) ? (int) $_POST["pet_id"] : 0);
    }

    $_SESSION["pet_flash"] = $result;

    // Keep the Dogs / Cats tab the admin was on (after adding a pet, go back to ALL so the new pet is visible)
    $backFilter = isset($_POST["filter"]) ? $_POST["filter"] : "all";
    if ($petAction === "add" || ($backFilter !== "dog" && $backFilter !== "cat")) {
        $backFilter = "all";
    }
    header("Location: admin_ourfurbabies.php" . ($backFilter !== "all" ? "?filter=" . $backFilter : "") . "#pets");
    exit;
}

/* ---------- Donation form ---------- */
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
        header("Location: admin_ourfurbabies.php?donation=error");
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
        header("Location: admin_ourfurbabies.php?donation=success");
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION["donation_error"] = $e->getMessage();
        header("Location: admin_ourfurbabies.php?donation=error");
    }
    exit;
}

$pets = array();

try {
    $petDb = new mysqli("localhost", "root", "", "db_supremo");
    $petDb->set_charset("utf8");
    $petRes = $petDb->query(
        "SELECT f.furbaby_Num, f.petName, f.petCategory, f.petImage, f.petInfo, f.adoptionStatus, f.adoptedByEmail,
                (SELECT CONCAT(p.firstName, ' ', p.lastName)
                   FROM petadoption_form p
                  WHERE p.petToAdopt = f.petName AND p.emailAddress = f.adoptedByEmail AND p.requestStatus = 'Approved'
                  ORDER BY p.petAdoption_Form DESC LIMIT 1) AS adopterName
           FROM furbabies f
          ORDER BY f.furbaby_Num"
    );
    while ($petRow = $petRes->fetch_assoc()) {
        $pets[] = $petRow;
    }
    $petRes->close();
    $petDb->close();
} catch (Exception $e) {
    error_log($e->getMessage());
}

$petFlash = null;
if (isset($_SESSION["pet_flash"])) {
    $petFlash = $_SESSION["pet_flash"];
    unset($_SESSION["pet_flash"]);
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
  <link rel="stylesheet" href="admin_ourfurbabies_style.css">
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

  <!-- Admin: add / delete pets -->
  <style>
    .pet-admin-bar { max-width: 1200px; margin: 0 auto 22px; display: flex; justify-content: flex-end; }
    .pet-admin-bar .pet-add-btn { margin: 0; border: none; cursor: pointer; font-size: 1rem; font-family: inherit; }

    .pet-card { position: relative; }
    .pet-card .btn-adopted:has(+ .pet-relist-form) { margin-bottom: 10px; }
    .pet-relist-form { width: calc(100% - 40px); margin: 0 20px 20px; padding: 0; }
    .pet-relist-btn { display: block; width: 100%; box-sizing: border-box; border: 2px solid #5aa469; cursor: pointer; font-family: inherit; font-size: 1rem; font-weight: 700; text-align: center; padding: 12px 18px; border-radius: 8px; background: #5aa469; color: #fff; transition: background 0.2s, border-color 0.2s; }
    .pet-relist-btn:hover { background: #488a56; border-color: #488a56; }
    .pet-delete-form { position: absolute; top: 10px; right: 10px; z-index: 5; margin: 0; }
    .pet-delete-btn { width: 34px; height: 34px; border: none; border-radius: 50%; background: rgba(201, 89, 74, 0.95); color: #fff; font-size: 22px; line-height: 1; cursor: pointer; box-shadow: 0 4px 10px rgba(0,0,0,0.25); transition: background 0.2s, transform 0.2s; }
    .pet-delete-btn:hover { background: #ac4638; transform: scale(1.1); }

    .pet-modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.65); align-items: center; justify-content: center; z-index: 10001; padding: 20px; backdrop-filter: blur(4px); }
    .pet-modal.open { display: flex; }
    .pet-modal-box { position: relative; width: 460px; max-width: 100%; max-height: 92vh; overflow-y: auto; background: #fff; border-radius: 20px; padding: 28px 30px; box-shadow: 0 25px 70px rgba(0,0,0,0.35); }
    .pet-modal-box h2 { margin: 0 0 6px; font-size: 1.7rem; color: #222; }
    .pet-modal-box > p { margin: 0 0 16px; color: #666; font-size: 0.95rem; }
    .pet-modal-close { position: absolute; top: 12px; right: 16px; background: none; border: none; font-size: 30px; color: #333; cursor: pointer; line-height: 1; }
    .pet-modal-close:hover { color: #f29b59; }
    #addPetForm label { display: block; margin: 12px 0 5px; font-weight: 700; color: #6b4935; font-size: 0.95rem; }
    #addPetForm input[type="text"],
    #addPetForm select { width: 100%; padding: 11px 12px; border: 1px solid #ccc; border-radius: 8px; font-size: 1rem; font-family: inherit; background: #fff; }
    #addPetForm input[type="file"] { width: 100%; font-size: 0.95rem; }
    #addPetForm input:focus,
    #addPetForm select:focus { outline: none; border-color: #f29b59; }
    #addPetForm small { display: block; margin-top: 4px; color: #888; font-size: 0.8rem; }
    .pet-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    #addPetForm .pet-submit { display: block; width: 100%; margin: 20px 0 0; border: none; cursor: pointer; font-size: 1rem; font-family: inherit; text-align: center; }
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

  <?php if ($petFlash !== null): ?>
    <div class="donation-alert <?php echo htmlspecialchars($petFlash[0]); ?>" onclick="this.style.display='none'">
      <?php echo htmlspecialchars($petFlash[1]); ?>
    </div>
  <?php endif; ?>

  <header class="page-header">
    <?php include "admin_nav.php"; ?>
  </header>

  <main>
    <section class="adoption-hero">
      <div class="adoption-container">
        <div class="adoption-left">
          <h1>Adopt a shelter Cat or Dog</h1>
          <p>
            Our shelter is home to a variety of loving pets, each waiting for the chance to join a caring family. From playful puppies and curious kittens to gentle adult companions, every animal has a unique personality and story to share.
          </p>
          <a href="admin_adoptionform.php#adoption-form" class="btn">Apply Now</a>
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
            <a href="admin_faqs.php" class="btn btn-secondary">Adoption FAQ</a>
          </div>
        </div>
      </div>

      <div id = "filters" class="filters">
    <a href="#" class="btn btn-pill active" data-filter="all">ALL</a>
    <a href="#" class="btn btn-pill" data-filter="dog">DOGS</a>
    <a href="#" class="btn btn-pill" data-filter="cat">CATS</a>
  </div>
    </section>

    <section class="pet-gallery" id="pets">

      <?php if ($isAdmin): ?>
      <div class="pet-admin-bar">
        <button type="button" class="btn pet-add-btn" id="openAddPet">+ Add Pet</button>
      </div>
      <?php endif; ?>

      <div class="pet-grid">
        <?php foreach ($pets as $p): $isAdopted = ($p["adoptionStatus"] === "Adopted"); ?>
        <article class="pet-card <?php echo $isAdopted ? "is-adopted" : ""; ?>" data-category="<?php echo htmlspecialchars(strtolower(trim($p["petCategory"]))); ?>">

          <?php if ($isAdmin): ?>
          <form class="pet-delete-form" action="admin_ourfurbabies.php" method="POST"
                onsubmit="return confirm(<?php echo htmlspecialchars(json_encode("Delete " . $p["petName"] . " from the list? This cannot be undone."), ENT_QUOTES); ?>);">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <input type="hidden" name="pet_action" value="delete">
            <input type="hidden" name="filter" class="current-filter" value="all">
            <input type="hidden" name="pet_id" value="<?php echo (int) $p["furbaby_Num"]; ?>">
            <button type="submit" class="pet-delete-btn" title="Delete <?php echo htmlspecialchars($p["petName"]); ?>" aria-label="Delete <?php echo htmlspecialchars($p["petName"]); ?>">&times;</button>
          </form>
          <?php endif; ?>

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
            <?php if ($isAdmin): ?>
            <form class="pet-relist-form" action="admin_ourfurbabies.php" method="POST"
                  onsubmit="return confirm(<?php echo htmlspecialchars(json_encode("List " . $p["petName"] . " for adoption again?\n\nCurrent owner: " . (trim((string) $p["adopterName"]) !== "" ? trim((string) $p["adopterName"]) . (!empty($p["adoptedByEmail"]) ? " (" . $p["adoptedByEmail"] . ")" : "") : (!empty($p["adoptedByEmail"]) ? $p["adoptedByEmail"] : "not recorded")) . "\n\nTheir adoption record stays in their profile history."), ENT_QUOTES); ?>);">
              <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
              <input type="hidden" name="pet_action" value="relist">
              <input type="hidden" name="filter" class="current-filter" value="all">
              <input type="hidden" name="pet_id" value="<?php echo (int) $p["furbaby_Num"]; ?>">
              <button type="submit" class="btn pet-relist-btn">&#8634; List for Adoption Again</button>
            </form>
            <?php endif; ?>
          <?php else: ?>
            <a href="admin_adoptionform.php?pet=<?php echo urlencode($p["petName"]); ?>" class="btn btn-outline">Adopt</a>
          <?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>

      <p id="noPets" style="display:none; text-align:center; color:#806f5a; font-size:1.1rem; margin-top:20px;">No pets in this category yet.</p>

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
          <a href="admin_donate.php" class="btn">HELP</a>
        </div>
      </div>

      <div class="donate-panel">
        <div class="donation-card">
          <button class="donate-close" aria-label="Close">×</button>
          <p class="donate-title">Be our superhero!</p>
          <p>Make a donation and find out more about our projects, partners, and what your donation can do.</p>
          <a href="admin_donate.php" class="btn btn-outline">DONATE</a>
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
          <form class="footer-subscribe" action="admin_contact_us.php#contact-form" method="get">
              <input type="email" name="email" placeholder="Email Address" class="footer-input" required>
              <button type="submit" class="footer-submit">Submit</button>
          </form>
        </div>
      </div>

      <div class="footer-links">
        <ul>
          <li><a href="admin_faqs.php">FAQs</a></li>
          <li><a href="#" class="open-privacy">PRIVACY POLICY</a></li>
          <li><a href="#" class = "terms-open">TERMS & CONDITIONS</a></li>
          <li><a href="#">SITE MAP</a></li>
          <li><a href="admin_contact_us.php">CONTACT US</a></li>
        </ul>
      </div>
    </div>
  </footer>

  <?php if ($isAdmin): ?>
  <!-- ADD PET MODAL (admins only) -->
  <div class="pet-modal" id="addPetModal">
    <div class="pet-modal-box">
      <button type="button" class="pet-modal-close" id="closeAddPet" aria-label="Close">&times;</button>
      <h2>Add a Pet</h2>
      <p>The pet will appear in the list right away.</p>

      <form action="admin_ourfurbabies.php" method="POST" enctype="multipart/form-data" id="addPetForm">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
        <input type="hidden" name="pet_action" value="add">
        <input type="hidden" name="filter" class="current-filter" value="all">

        <label for="petName">Name</label>
        <input type="text" id="petName" name="petName" maxlength="50" placeholder="e.g. Mochi" required>

        <div class="pet-row">
          <div>
            <label for="petCategory">Dog or Cat</label>
            <select id="petCategory" name="petCategory" required>
              <option value="" disabled selected>Choose</option>
              <option value="Dog">Dog</option>
              <option value="Cat">Cat</option>
            </select>
          </div>
          <div>
            <label for="petGender">Gender</label>
            <select id="petGender" name="petGender" required>
              <option value="" disabled selected>Choose</option>
              <option value="Male">Male</option>
              <option value="Female">Female</option>
            </select>
          </div>
        </div>

        <label for="petAge">Age</label>
        <input type="text" id="petAge" name="petAge" maxlength="40" placeholder="e.g. 5 weeks old" required>

        <label for="petImage">Picture</label>
        <input type="file" id="petImage" name="petImage" accept="image/jpeg,image/png,image/gif,image/webp" required>
        <small>JPG, PNG, GIF or WEBP, up to 5 MB.</small>

        <button type="submit" class="btn pet-submit">Add Pet</button>
      </form>
    </div>
  </div>
  <?php endif; ?>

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

<div class="popup-wrapper" id="donateModal">
    <div class="donation-popup">
        <div class="popup-left">
            <img src="pop-up/dog-popup.png" alt="Donate Now" class="hero-img">
            <img src="mainlogo/logo.png" class="mini-logo" alt="Logo"> 
            <h2>Make a Difference today!</h2>
            <p>When you donate with Supremo Furbabies, 100% of your donation will go to the shelter and help us provide care for our rescued animals.</p>
        </div>

        <div class="popup-right">
            <form action="admin_ourfurbabies.php" method="POST" id="donationForm">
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
    // ----- ALL / DOGS / CATS filter -----
    // Cards are read each time a filter is applied, so pets added by an admin are always included.
    const filterBtns = document.querySelectorAll(".filters .btn-pill");
    const currentFilterInputs = document.querySelectorAll(".current-filter");
    const noPets = document.getElementById("noPets");

    function normalizeCategory(value) {
        return (value || "").trim().toLowerCase().replace(/s$/, "");   // "Dogs" / "dog" -> "dog"
    }

    function applyFilter(filter) {
        filterBtns.forEach(b => b.classList.toggle("active", b.getAttribute("data-filter") === filter));

        let visible = 0;
        document.querySelectorAll(".pet-card").forEach(card => {
            const show = (filter === "all" || normalizeCategory(card.getAttribute("data-category")) === filter);
            card.style.display = show ? "flex" : "none";
            if (show) visible++;
        });

        if (noPets) noPets.style.display = (visible === 0) ? "block" : "none";

        // remember the tab for the add / delete forms
        currentFilterInputs.forEach(input => { input.value = filter; });
    }

    filterBtns.forEach(btn => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();
            applyFilter(btn.getAttribute("data-filter"));
        });
    });

    const startFilter = new URLSearchParams(window.location.search).get("filter");
    applyFilter(startFilter === "dog" || startFilter === "cat" ? startFilter : "all");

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

    // ----- Admin: add pet modal -----
    const addPetModal = document.getElementById("addPetModal");
    const openAddPet  = document.getElementById("openAddPet");
    const closeAddPet = document.getElementById("closeAddPet");

    if (addPetModal && openAddPet && closeAddPet) {
        openAddPet.addEventListener("click", () => addPetModal.classList.add("open"));
        closeAddPet.addEventListener("click", () => addPetModal.classList.remove("open"));

        addPetModal.addEventListener("click", (e) => {
            if (e.target === addPetModal) addPetModal.classList.remove("open");
        });

        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape") addPetModal.classList.remove("open");
        });
    }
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