<?php
session_start();
mysqli_report(MYSQLI_REPORT_OFF);

function app_hash_password($password) {

    if (function_exists('password_hash')) {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    if (function_exists('openssl_random_pseudo_bytes')) {
        $salt = bin2hex(openssl_random_pseudo_bytes(8));
    } else {
        $salt = '';
        for ($i = 0; $i < 16; $i++) {
            $salt .= dechex(mt_rand(0, 15));
        }
    }

    $h = hash('sha256', $salt . $password);
    for ($i = 0; $i < 5000; $i++) {
        $h = hash('sha256', $h . $salt . $password);
    }

    return '$s$' . $salt . '$' . $h;
}

function app_verify_password($password, $hash) {

    if (substr($hash, 0, 3) === '$s$') {

        $parts = explode('$', $hash);
        if (count($parts) !== 4) {
            return false;
        }

        $salt = $parts[2];
        $h = hash('sha256', $salt . $password);
        for ($i = 0; $i < 5000; $i++) {
            $h = hash('sha256', $h . $salt . $password);
        }

        if (strlen($h) !== strlen($parts[3])) {
            return false;
        }

        $diff = 0;
        for ($i = 0; $i < strlen($h); $i++) {
            $diff |= ord($h[$i]) ^ ord($parts[3][$i]);
        }
        return $diff === 0;
    }

    if (strlen($hash) === 60 && function_exists('password_verify')) {
        return password_verify($password, $hash);
    }

    return false;
}

$servername = "localhost";
$db_user    = "supremo";
$db_pass    = "";
$dbname     = "db_supremo";

$conn = mysqli_connect($servername, $db_user, $db_pass, $dbname);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8");

/* ---------- Adds firstName / lastName to an existing table ----------
   Old accounts only have fullName, so the last word becomes the last name
   and everything before it becomes the first name. */
function ensure_name_columns($conn, $table) {

    $cols = array();
    $res  = mysqli_query($conn, "SHOW COLUMNS FROM " . $table);

    if (!$res) {
        return mysqli_error($conn);
    }

    while ($row = mysqli_fetch_assoc($res)) {
        $cols[strtolower($row["Field"])] = true;
    }
    mysqli_free_result($res);

    foreach (array("firstName", "lastName") as $col) {
        if (!isset($cols[strtolower($col)])) {
            $sql = "ALTER TABLE " . $table . " ADD COLUMN " . $col . " varchar(100) NOT NULL DEFAULT ''";
            if (!mysqli_query($conn, $sql)) {
                return mysqli_error($conn);
            }
        }
    }

    $backfill = "UPDATE " . $table . " SET
        firstName = IF(LOCATE(' ', TRIM(fullName)) > 0,
            TRIM(LEFT(TRIM(fullName), CHAR_LENGTH(TRIM(fullName)) - CHAR_LENGTH(SUBSTRING_INDEX(TRIM(fullName), ' ', -1)))),
            TRIM(fullName)),
        lastName = IF(LOCATE(' ', TRIM(fullName)) > 0,
            SUBSTRING_INDEX(TRIM(fullName), ' ', -1),
            '')
        WHERE firstName = '' AND lastName = '' AND fullName <> ''";

    if (!mysqli_query($conn, $backfill)) {
        return mysqli_error($conn);
    }

    return true;
}

function ensure_login_table($conn) {

    $cols = array();
    $res  = mysqli_query($conn, "SHOW COLUMNS FROM log_in");

    if (!$res) {
        $create = "CREATE TABLE log_in (
            log_in_num int(11) NOT NULL auto_increment,
            userName varchar(100) NOT NULL,
            password varchar(255) NOT NULL,
            fullName varchar(100) NOT NULL,
            firstName varchar(100) NOT NULL DEFAULT '',
            lastName varchar(100) NOT NULL DEFAULT '',
            emailAddress varchar(100) NOT NULL,
            PRIMARY KEY (log_in_num),
            UNIQUE KEY userName (userName)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8";

        if (!mysqli_query($conn, $create)) {
            return mysqli_error($conn);
        }
        return true;
    }

    while ($row = mysqli_fetch_assoc($res)) {
        $cols[strtolower($row["Field"])] = $row["Type"];
    }
    mysqli_free_result($res);

    $alter = array();

    if (!isset($cols["fullname"])) {
        $alter[] = "ADD COLUMN fullName varchar(100) NOT NULL";
    }

    if (isset($cols["email"]) && !isset($cols["emailaddress"])) {
        $alter[] = "CHANGE email emailAddress varchar(100) NOT NULL";
    } elseif (!isset($cols["emailaddress"])) {
        $alter[] = "ADD COLUMN emailAddress varchar(100) NOT NULL";
    }

    if (isset($cols["password"]) && preg_match('/varchar\((\d+)\)/i', $cols["password"], $m) && (int)$m[1] < 60) {
        $alter[] = "MODIFY password varchar(255) NOT NULL";
    }

    foreach ($alter as $change) {
        if (!mysqli_query($conn, "ALTER TABLE log_in " . $change)) {
            return mysqli_error($conn);
        }
    }

    $idx = mysqli_query($conn, "SHOW INDEX FROM log_in WHERE Key_name = 'userName'");
    $n   = $idx ? mysqli_num_rows($idx) : 0;
    if ($idx) {
        mysqli_free_result($idx);
    }
    if ($n !== 1) {
        $drop = ($n > 1) ? "DROP INDEX userName, " : "";
        mysqli_query($conn, "ALTER TABLE log_in " . $drop . "ADD UNIQUE KEY userName (userName)");
    }

    return ensure_name_columns($conn, "log_in");
}

function ensure_signup_table($conn) {

    $res = mysqli_query($conn, "SHOW COLUMNS FROM sign_up");

    if ($res) {
        mysqli_free_result($res);
        return ensure_name_columns($conn, "sign_up");
    }

    $create = "CREATE TABLE sign_up (
        sign_up_num int(11) NOT NULL auto_increment,
        fullName varchar(100) NOT NULL,
        firstName varchar(100) NOT NULL DEFAULT '',
        lastName varchar(100) NOT NULL DEFAULT '',
        userName varchar(100) NOT NULL,
        emailAddress varchar(100) NOT NULL,
        password varchar(100) NOT NULL,
        `re-password` varchar(100) NOT NULL,
        PRIMARY KEY (sign_up_num),
        UNIQUE KEY emailAddress (emailAddress)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";

    if (!mysqli_query($conn, $create)) {
        return mysqli_error($conn);
    }

    return true;
}

/* ---------- Admin accounts ----------
   Creates the `admins` table the first time and adds the 5 admin accounts
   (passwords are stored hashed). Once the accounts exist you can delete the
   $seed list below - it only runs when the table is empty. */
function ensure_admins_table($conn) {

    $create = "CREATE TABLE IF NOT EXISTS admins (
        admin_num int(11) NOT NULL auto_increment,
        userName varchar(100) NOT NULL,
        emailAddress varchar(100) NOT NULL,
        password varchar(255) NOT NULL,
        PRIMARY KEY (admin_num),
        UNIQUE KEY userName (userName),
        UNIQUE KEY emailAddress (emailAddress)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";

    if (!mysqli_query($conn, $create)) {
        return mysqli_error($conn);
    }

    $res   = mysqli_query($conn, "SELECT COUNT(*) FROM admins");
    $row   = $res ? mysqli_fetch_row($res) : array(1);
    $count = (int) $row[0];
    if ($res) {
        mysqli_free_result($res);
    }

    if ($count === 0) {

        $seed = array(
            array("Admin1", "admin1Supremo@gmail.com", "admin12345"),
            array("Admin2", "admin2Supremo@gmail.com", "admin23456"),
            array("Admin3", "admin3Supremo@gmail.com", "admin34567"),
            array("Admin4", "admin4Supremo@gmail.com", "admin45678"),
            array("Admin5", "admin5Supremo@gmail.com", "admin56789")
        );

        $stmt = mysqli_prepare(
            $conn,
            "INSERT IGNORE INTO admins (userName, emailAddress, password) VALUES (?, ?, ?)"
        );

        if (!$stmt) {
            return mysqli_error($conn);
        }

        foreach ($seed as $a) {
            $name  = $a[0];
            $mail  = $a[1];
            $hash  = app_hash_password($a[2]);
            mysqli_stmt_bind_param($stmt, "sss", $name, $mail, $hash);
            mysqli_stmt_execute($stmt);
        }
        mysqli_stmt_close($stmt);
    }

    return true;
}

function create_account($conn, $firstname, $lastname, $username, $email, $hash) {

    /* fullName is still saved so other pages that read it keep working */
    $fullname = $firstname . " " . $lastname;

    mysqli_autocommit($conn, false);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO log_in (userName, password, fullName, firstName, lastName, emailAddress)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        mysqli_rollback($conn);
        mysqli_autocommit($conn, true);
        return array("ok" => false, "error" => "Sorry, something went wrong. Please try again later.");
    }

    mysqli_stmt_bind_param($stmt, "ssssss", $username, $hash, $fullname, $firstname, $lastname, $email);

    if (!mysqli_stmt_execute($stmt)) {
        $errno = mysqli_stmt_errno($stmt);
        mysqli_stmt_close($stmt);
        mysqli_rollback($conn);
        mysqli_autocommit($conn, true);

        if ($errno == 1062) {
            return array("ok" => false, "error" => "That username is already taken.");
        }
        return array("ok" => false, "error" => "Sorry, we couldn't create your account. Please try again.");
    }

    $newId = mysqli_stmt_insert_id($stmt);
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO sign_up (fullName, firstName, lastName, userName, emailAddress, password, `re-password`)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        mysqli_rollback($conn);
        mysqli_autocommit($conn, true);
        return array("ok" => false, "error" => "Sorry, something went wrong. Please try again later.");
    }

    mysqli_stmt_bind_param($stmt, "sssssss", $fullname, $firstname, $lastname, $username, $email, $hash, $hash);

    if (!mysqli_stmt_execute($stmt)) {
        $errno = mysqli_stmt_errno($stmt);
        mysqli_stmt_close($stmt);
        mysqli_rollback($conn);
        mysqli_autocommit($conn, true);

        if ($errno == 1062) {
            return array("ok" => false, "error" => "That email address is already registered.");
        }
        return array("ok" => false, "error" => "Sorry, we couldn't create your account. Please try again.");
    }

    mysqli_stmt_close($stmt);
    mysqli_commit($conn);
    mysqli_autocommit($conn, true);

    return array("ok" => true, "id" => $newId);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $setup = ensure_login_table($conn);
    if ($setup !== true) {
        die("Database setup failed: " . htmlspecialchars($setup));
    }

    $setup = ensure_signup_table($conn);
    if ($setup !== true) {
        die("Database setup failed: " . htmlspecialchars($setup));
    }

    $setup = ensure_admins_table($conn);
    if ($setup !== true) {
        die("Database setup failed: " . htmlspecialchars($setup));
    }
}

$error = "";
$signup_error = "";

$show_signup = isset($_GET["view"]) && $_GET["view"] === "signup";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["login"])) {

    $username = trim($_POST["username"]);
    $password = $_POST["password"];

    if ($username === "" || $password === "") {

        $error = "Please enter your username and password.";

    } else {

        /* ---------- 1) Admin login (username OR email) -> admin page ---------- */
        $admStmt = mysqli_prepare(
            $conn,
            "SELECT admin_num, userName, emailAddress, password
             FROM admins
             WHERE LOWER(userName) = LOWER(?) OR LOWER(emailAddress) = LOWER(?)
             LIMIT 1"
        );

        if ($admStmt) {
            mysqli_stmt_bind_param($admStmt, "ss", $username, $username);
            mysqli_stmt_execute($admStmt);
            $aId = $aUser = $aEmail = $aHash = "";
            mysqli_stmt_bind_result($admStmt, $aId, $aUser, $aEmail, $aHash);
            $adminFound = mysqli_stmt_fetch($admStmt);
            mysqli_stmt_close($admStmt);

            if ($adminFound && app_verify_password($password, $aHash)) {

                session_regenerate_id(true);

                $_SESSION["logged_in"] = true;
                $_SESSION["role"]      = "admin";
                $_SESSION["is_admin"]  = true;
                $_SESSION["user_id"]   = $aId;
                $_SESSION["username"]  = $aUser;
                $_SESSION["fullname"]  = $aUser;
                $_SESSION["firstname"] = $aUser;
                $_SESSION["lastname"]  = "";
                $_SESSION["email"]     = $aEmail;

                header("Location: adminprofile.php");
                exit();
            }
        }

        /* ---------- 2) Normal donor / adopter login -> profile page ---------- */
        $stmt = mysqli_prepare(
            $conn,
            "SELECT log_in_num, userName, password, fullName, firstName, lastName, emailAddress
             FROM log_in WHERE userName = ? LIMIT 1"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            $dbId = $dbUser = $dbHash = $dbFullName = $dbFirstName = $dbLastName = $dbEmail = "";
            mysqli_stmt_bind_result($stmt, $dbId, $dbUser, $dbHash, $dbFullName, $dbFirstName, $dbLastName, $dbEmail);
            $found = mysqli_stmt_fetch($stmt);
            mysqli_stmt_close($stmt);

            if ($found && app_verify_password($password, $dbHash)) {

                session_regenerate_id(true);

                $_SESSION["logged_in"] = true;
                $_SESSION["user_id"]   = $dbId;
                $_SESSION["username"]  = $dbUser;
                $_SESSION["fullname"]  = $dbFullName;
                $_SESSION["firstname"] = $dbFirstName;
                $_SESSION["lastname"]  = $dbLastName;
                $_SESSION["email"]     = $dbEmail;
                unset($_SESSION["role"], $_SESSION["is_admin"]);

                header("Location: profile.php");
                exit();

            } else {

                $error = "Incorrect username or password.";
            }

        } else {

            $error = "Sorry, something went wrong. Please try again later.";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["signup"])) {

    $firstname = trim($_POST["firstname"]);
    $lastname = trim($_POST["lastname"]);
    $username = trim($_POST["signup_username"]);
    $email = trim($_POST["email"]);
    $password = $_POST["password"];
    $confirm_password = $_POST["confirm_password"];
    $fullname = $firstname . " " . $lastname;

    if (
        $firstname === "" ||
        $lastname === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {

        $signup_error = "Please fill in all fields.";

    } elseif (strlen($fullname) > 100 || strlen($username) > 100 || strlen($email) > 100) {

        $signup_error = "Your combined name, username and email must each be 100 characters or fewer.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $signup_error = "Please enter a valid email address.";

    } elseif (strlen($password) < 8) {

        $signup_error = "Password must be at least 8 characters long.";

    } elseif ($password !== $confirm_password) {

        $signup_error = "PASSWORDS DO NOT MATCH.";

    } else {

        $hash = app_hash_password($password);

        $result = create_account($conn, $firstname, $lastname, $username, $email, $hash);

        if ($result["ok"]) {

            session_regenerate_id(true);

            $_SESSION["logged_in"] = true;
            $_SESSION["user_id"]   = $result["id"];
            $_SESSION["fullname"]  = $fullname;
            $_SESSION["firstname"] = $firstname;
            $_SESSION["lastname"]  = $lastname;
            $_SESSION["username"]  = $username;
            $_SESSION["email"]     = $email;
            unset($_SESSION["role"], $_SESSION["is_admin"]);

            header("Location: profile.php");
            exit();

        } else {

            $signup_error = $result["error"];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="home-style.css">

    <link rel="stylesheet" href="login-style.css">

    <title>Supremo Furbabies - Log In / Sign Up</title>
<link rel="stylesheet" href="footer.css">
</head>

<body>

<?php include "user_navbar.php"; ?>


<section class="hero login-hero">

    <div class="auth-card view <?php echo (!$show_signup && empty($signup_error)) ? 'active' : ''; ?>" id="login-view">

        <h1>Log In</h1>

        <p class="subtitle">
            Welcome back! Please log in to your account.
        </p>

        <form method="POST">

        <?php if (!empty($error)): ?>
          <p class="auth-error">
            <?php echo htmlspecialchars($error); ?>
          </p>
        <?php endif; ?>

            <div class="field">
                <label>Username:</label>

                <input
                    type="text"
                    name="username"
                    placeholder="Enter Username"
                    required
                >
            </div>

            <div class="field">
                <label>Password:</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter Password"
                    required
                >
            </div>

            <button
                type="submit"
                name="login"
                class="submit-btn"
            >
                Log In
            </button>

        </form>

        <p class="switch-line">
            Don't have an account yet?
            <a onclick="showView('signup')">Sign Up</a>
        </p>

    </div>


    <div class="auth-card view <?php echo ($show_signup || !empty($signup_error)) ? 'active' : ''; ?>" id="signup-view">

        <h1>Create Your Account</h1>

        <p class="subtitle">
            Tell us more about you.
        </p>

        <?php if (!empty($signup_error)): ?>
          <p class="auth-error">
            <?php echo htmlspecialchars($signup_error); ?>
          </p>
        <?php endif; ?>

        <form method="POST">

            <div class="field">
                <label>First Name:</label>

                <input
                    type="text"
                    name="firstname"
                    placeholder="Enter your first name"
                    maxlength="50"
                    required
                >
            </div>

            <div class="field">
                <label>Last Name:</label>

                <input
                    type="text"
                    name="lastname"
                    placeholder="Enter your last name"
                    maxlength="49"
                    required
                >
            </div>

            <div class="field">
                <label>Username:</label>

                <input
                    type="text"
                    name="signup_username"
                    placeholder="Create Username"
                    maxlength="100"
                    required
                >
            </div>

            <div class="field">
                <label>Email Address:</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Email Address"
                    maxlength="100"
                    required
                >
            </div>

            <div class="field">
                <label>Create Password:</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Create password"
                    minlength="8"
                    required
                >
            </div>

            <div class="field">
                <label>Confirm Password:</label>

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Re-enter your password"
                    minlength="8"
                    required
                >
            </div>

            <button
                type="submit"
                name="signup"
                class="submit-btn"
            >
                Sign Up
            </button>

        </form>

        <p class="switch-line">
            Already have an account?
            <a onclick="showView('login')">Log In</a>
        </p>

    </div>

</section>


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

            <div class="email-input-wrapper">
                <form class="footer-subscribe" action="contactus.php#contact-form" method="get">
<input type="email" name="email" placeholder="Email Address" class="footer-input" required>
<button type="submit" class="footer-submit">Submit</button>
</form>
            </div>

        </div>

        <div class="footer-links">

            <ul>

                <li>
                    <a href="faqs.php">FAQs</a>
                </li>

                <li>
                    <a href="contactus.php#privacy-section">
                        PRIVACY POLICY
                    </a>
                </li>

                <li>
                    <a href="#">
                        TERMS & CONDITIONS
                    </a>
                </li>

                <li>
                    <a href="#">
                        SITE MAP
                    </a>
                </li>

                <li>
                    <a href="contactus.php">
                        CONTACT US
                    </a>
                </li>

            </ul>

        </div>

    </div>

</footer>

<script>

function showView(name) {

    document
        .getElementById('login-view')
        .classList.remove('active');

    document
        .getElementById('signup-view')
        .classList.remove('active');

    document
        .getElementById(name + '-view')
        .classList.add('active');
}

window.addEventListener("scroll", function () {

    const nav = document.querySelector(".navbar");

    if (window.scrollY > 50) {
        nav.style.background = "rgba(0,0,0,0.85)";
        nav.style.boxShadow = "0 4px 12px rgba(0,0,0,0.2)";
    } else {
        nav.style.background = "rgba(0,0,0,0.65)";
        nav.style.boxShadow = "none";
    }

});

</script>

</body>
</html>