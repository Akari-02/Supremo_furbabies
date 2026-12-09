<?php
session_start();

/* ---------- Access control: logged in AND admin ---------- */
if (!isset($_SESSION["logged_in"]) || $_SESSION["logged_in"] !== true) {
    header("Location: login.php");
    exit();
}

$isAdmin = (isset($_SESSION["role"]) && $_SESSION["role"] === "admin")
        || (isset($_SESSION["is_admin"]) && $_SESSION["is_admin"] === true);

if (!$isAdmin) {
    // not an admin: go to the admin page (it shows an "Admin access only" notice)
    header("Location: adminprofile.php");
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($v) {
    return htmlspecialchars($v, ENT_QUOTES, "UTF-8");
}

function db_connect() {
    $db = new mysqli("localhost", "root", "", "db_supremo");
    $db->set_charset("utf8");
    return $db;
}

$username = isset($_SESSION["username"]) ? $_SESSION["username"] : "Admin";
$email    = isset($_SESSION["email"]) ? $_SESSION["email"] : "";

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = md5(uniqid(mt_rand(), true));
}

$replyNotice = "";
$replyType   = "";
if (isset($_SESSION["reply_notice"])) {
    $replyNotice = (string) $_SESSION["reply_notice"];
    $replyType   = isset($_SESSION["reply_type"]) ? (string) $_SESSION["reply_type"] : "success";
    unset($_SESSION["reply_notice"], $_SESSION["reply_type"]);
}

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
        $rError = "Please enter a reply (max 500 characters).";
    }

    if ($rError === "") {
        try {
            $rDb   = db_connect();
            $rStmt = $rDb->prepare("INSERT INTO admin_messages (recipientEmail, subject, messageBody, isRead) VALUES (?, ?, ?, 0)");
            $rStmt->bind_param("sss", $rTo, $rSubject, $rBody);
            $rStmt->execute();
            $rStmt->close();
            $rDb->close();
            $_SESSION["reply_notice"] = "Your reply was sent to " . $rTo . ".";
            $_SESSION["reply_type"]   = "success";
        } catch (Exception $e) {
            error_log($e->getMessage());
            $_SESSION["reply_notice"] = "Sorry, we couldn't send your reply. " . $e->getMessage();
            $_SESSION["reply_type"]   = "error";
        }
    } else {
        $_SESSION["reply_notice"] = $rError;
        $_SESSION["reply_type"]   = "error";
    }

    header("Location: admin_messages.php");
    exit();
}

/* ---------- Search ---------- */
$search = isset($_GET["q"]) ? trim($_GET["q"]) : "";
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

/* ---------- Load Contact Us messages (table: contactus) ---------- */
$messages  = array();
$total     = 0;
$loadError = "";

try {
    $db = db_connect();

    $res = $db->query("SELECT COUNT(*) FROM contactus");
    $r = $res->fetch_row();
    $total = (int) $r[0];
    $res->close();

    $createdSel = "NULL";
    $chkCol = $db->query("SHOW COLUMNS FROM contactus LIKE 'createdAt'");
    if ($chkCol->num_rows > 0) {
        $createdSel = "createdAt";
    }
    $chkCol->close();

    $sql = "SELECT contactUs_num, fullName, phoneNumber, emailAddress, contactUsMessage, " . $createdSel . " AS createdAt
            FROM contactus";
    if ($search !== "") {
        $sql .= " WHERE fullName LIKE ? OR emailAddress LIKE ? OR phoneNumber LIKE ? OR contactUsMessage LIKE ?";
    }
    $sql .= " ORDER BY contactUs_num DESC LIMIT 200";

    $q = $db->prepare($sql);
    if ($search !== "") {
        $like = "%" . $search . "%";
        $q->bind_param("ssss", $like, $like, $like, $like);
    }
    $q->execute();
    $mId = 0; $mName = ""; $mPhone = ""; $mEmail = ""; $mText = ""; $mCreated = null;
    $q->bind_result($mId, $mName, $mPhone, $mEmail, $mText, $mCreated);
    while ($q->fetch()) {
        $messages[] = array(
            "id"      => (int) $mId,
            "name"    => (string) $mName,
            "phone"   => (string) $mPhone,
            "email"   => (string) $mEmail,
            "message" => (string) $mText,
            "created" => $mCreated
        );
    }
    $q->close();
    $db->close();
} catch (Exception $e) {
    error_log($e->getMessage());
    $loadError = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Messages - Supremo Furbabies</title>

    <link rel="stylesheet" href="profile-style.css">
    <link rel="stylesheet" href="adminprofile.css">
    <link rel="stylesheet" href="admin_terms.css">
    <link rel="stylesheet" href="admin_privacy_pop-up_style.css">
    <link rel="stylesheet" href="admin_footer.css">

    <style>
        .reply-alert { margin: 0 0 18px; }
        button.review-btn { border: none; font-family: inherit; cursor: pointer; }
        .reply-overlay { display: none; position: fixed; inset: 0; z-index: 99999; align-items: center; justify-content: center; padding: 20px; background: rgba(0, 0, 0, 0.65); }
        .reply-overlay.active { display: flex; }
        .reply-card { position: relative; width: 100%; max-width: 560px; max-height: 92vh; overflow-y: auto; background: #fff; border-radius: 8px; padding: 30px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); }
        .reply-card h3 { color: #6b4935; font-size: 24px; margin-bottom: 18px; }
        .reply-card label { display: block; margin-bottom: 6px; font-weight: 600; color: #444; }
        .reply-card input, .reply-card textarea { width: 100%; padding: 12px; margin-bottom: 18px; border: 1px solid #ccc; border-radius: 6px; font-size: 15px; font-family: inherit; }
        .reply-card input[readonly] { background: #f3efe4; color: #6b6b6b; }
        .reply-card textarea { min-height: 120px; resize: vertical; }
        .reply-card input:focus, .reply-card textarea:focus { outline: none; border-color: #f3a05b; }
        .reply-send { display: inline-block; background: #f3a05b; color: #fff; font-size: 16px; font-weight: bold; font-family: inherit; padding: 12px 24px; border: none; border-radius: 6px; cursor: pointer; }
        .reply-send:hover { background: #d48f4d; }
        .reply-close { position: absolute; top: 10px; right: 16px; background: none; border: none; font-size: 30px; color: #555; cursor: pointer; line-height: 1; }
        .reply-close:hover { color: #e6a765; }
    </style>

    <style>
        /* ---------- Messages table ---------- */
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
            padding: 12px;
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
            overflow-wrap: anywhere;
        }

        .donation-table .d-sub {
            font-size: 12px;
            color: #806f5a;
        }

        .donation-table .d-date {
            white-space: nowrap;
        }

        .donation-table .d-text {
            font-size: 14px;
            color: #333;
            overflow-wrap: anywhere;
            min-width: 220px;
        }

        .donation-table .d-actions .review-btn {
            padding: 8px 14px;
            white-space: nowrap;
        }

        /* ---------- Wider layout (same as Donations / Adoption Requests) ---------- */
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
        }
    </style>
</head>

<body>

<?php $adminActive = "message"; include "admin_nav.php"; ?>


<main class="profile-page view-wide">
<div class="page-wrap">

    <!-- WELCOME -->

    <section class="welcome-section">
        <svg class="welcome-paws" width="90" height="90" viewBox="0 0 90 90"><use href="#paws"/></svg>
        <div>
            <h1>MESSAGES</h1>
            <p class="email">✉ Messages sent through the Contact Us form · signed in as <?php echo h($username); ?></p>
        </div>
    </section>

    <?php if ($loadError !== ""): ?>
        <div class="admin-alert error">
            Could not load the messages: <?php echo h($loadError); ?>
        </div>
    <?php endif; ?>

    <section class="profile-content">

        <!-- LEFT: SUMMARY -->

        <div class="profile-card">

            <div class="profile-picture"><svg width="58" height="58" viewBox="0 0 90 90"><use href="#paws"/></svg></div>
            <h2>Messages</h2>
            <p class="profile-email">From the Contact Us page</p>

            <div class="profile-divider"></div>

            <div class="profile-stat">
                <span class="stat-icon heart">✉</span>
                <div>
                    <small>Total Messages</small>
                    <strong><?php echo $total; ?></strong>
                </div>
            </div>

            <div class="profile-stat">
                <span class="stat-icon"><svg width="38" height="38" viewBox="0 0 90 90"><use href="#paws"/></svg></span>
                <div>
                    <small><?php echo $search !== "" ? "Matching Search" : "Showing"; ?></small>
                    <strong><?php echo count($messages); ?></strong>
                </div>
            </div>

            <a href="adminprofile.php?view=requests" class="logout-btn back-btn">← Donation Requests</a>

        </div>


        <!-- RIGHT: MESSAGES -->

        <div class="adopted-section">

            <h2>Contact Us Messages</h2>

            <?php if ($replyNotice !== ""): ?>
                <div class="admin-alert reply-alert <?php echo $replyType === "error" ? "error" : "success"; ?>"><?php echo h($replyNotice); ?></div>
            <?php endif; ?>

            <form class="msg-search" action="admin_messages.php" method="GET">
                <input type="text" name="q" maxlength="100" value="<?php echo h($search); ?>"
                       placeholder="Search by name, email, phone or message">
                <button type="submit" class="btn-send-msg">Search</button>
                <?php if ($search !== ""): ?>
                    <a class="msg-clear" href="admin_messages.php">Clear</a>
                <?php endif; ?>
            </form>

            <?php if (empty($messages)): ?>
                <p class="empty-note">
                    <?php echo $search !== "" ? "No messages match your search." : "No messages received yet."; ?>
                </p>
            <?php else: ?>

            <div class="donation-table-wrap">
                <table class="donation-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Sender</th>
                            <th>Phone</th>
                            <th>Date Sent</th>
                            <th>Message</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($messages as $m): ?>
                        <tr>
                            <td>#<?php echo (int) $m["id"]; ?></td>

                            <td>
                                <div class="d-name"><?php echo h($m["name"]); ?></div>
                                <div class="d-email"><?php echo h($m["email"]); ?></div>
                            </td>

                            <td>📞 <?php echo h($m["phone"]); ?></td>

                            <td class="d-date">
                                <?php if ($m["created"] !== null && $m["created"] !== ""): ?>
                                    <?php echo h(date("M d, Y", strtotime($m["created"]))); ?>
                                    <div class="d-sub"><?php echo h(date("g:i A", strtotime($m["created"]))); ?></div>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <td class="d-text"><?php echo nl2br(h($m["message"])); ?></td>

                            <td class="d-actions">
                                <button type="button" class="review-btn reply-open"
                                        data-name="<?php echo h($m["name"]); ?>"
                                        data-email="<?php echo h($m["email"]); ?>">✉ Reply</button>
                            </td>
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

<div class="reply-overlay" id="replyModal">
    <div class="reply-card">
        <button type="button" class="reply-close" id="replyClose" aria-label="Close">&times;</button>
        <h3>Reply to <span id="replyName"></span></h3>
        <form action="admin_messages.php" method="post">
            <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">

            <label for="replyTo">To (Email) *</label>
            <input type="email" id="replyTo" name="reply_to" maxlength="100" readonly required>

            <label for="replySubject">Subject *</label>
            <input type="text" id="replySubject" name="reply_subject" maxlength="100" value="Re: Your message to Supremo Furbabies" required>

            <label for="replyMessage">Your Reply *</label>
            <textarea id="replyMessage" name="reply_message" placeholder="Input Reply" maxlength="500" required></textarea>

            <button type="submit" class="reply-send">Send</button>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById("replyModal");
    var toInput = document.getElementById("replyTo");
    var nameBox = document.getElementById("replyName");
    var msgBox = document.getElementById("replyMessage");

    document.querySelectorAll(".reply-open").forEach(function (btn) {
        btn.addEventListener("click", function () {
            toInput.value = btn.getAttribute("data-email");
            nameBox.textContent = btn.getAttribute("data-name");
            msgBox.value = "";
            modal.classList.add("active");
            msgBox.focus();
        });
    });

    document.getElementById("replyClose").addEventListener("click", function () {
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

</body>
</html>