<?php
/* Shared "Secure donation" popup.

   Put it on any page with:      <?php include "donate_popup.php"; ?>
   (just before </body>, after session_start())

   Optional settings, set BEFORE the include:
     $donateAction   page that receives the form        (default: the current page)
     $donateTriggers CSS selector for buttons/links that open the popup   (default: ".open-donate")
     $donateCsrf     CSRF token, if the page checks one

   The payment methods come from donation_methods.php. */

require_once dirname(__FILE__) . "/donation_methods.php";

$dpAction   = (isset($donateAction) && $donateAction !== "") ? $donateAction : basename($_SERVER["PHP_SELF"]);
$dpTriggers = (isset($donateTriggers) && $donateTriggers !== "") ? $donateTriggers : ".open-donate";
$dpCsrf     = isset($donateCsrf) ? (string) $donateCsrf : "";
$dpEmail    = (isset($_SESSION["logged_in"]) && $_SESSION["logged_in"] === true && !empty($_SESSION["email"]))
    ? (string) $_SESSION["email"] : "";
?>
<style>
    .popup-wrapper { z-index: 9999; }
    .donation-popup { max-height: 92vh; overflow-y: auto; }
    .popup-right { max-height: 92vh; overflow-y: auto; }
    #donationForm { display: flex; flex-direction: column; gap: 10px; width: 100%; }
    #donationForm .input-container { width: 100%; }
    #donationForm select.custom-amount { width: 100%; }
    #donationForm .donate-btn { position: relative; z-index: 10; display: block; width: 100%; cursor: pointer; pointer-events: auto; }
</style>

<div class="popup-wrapper" id="donateModal">
    <div class="donation-popup">
        <div class="popup-left">
            <img src="pop-up/dog-popup.png" alt="Donate Now" class="hero-img">
            <img src="mainlogo/logo.png" class="mini-logo" alt="Logo">
            <h2 style="color: black;">Make a Difference today!</h2>
            <p style="color: black;">When you donate with Supremo Furbabies, 100% of your donation will go to the shelter and help us provide care for our rescued animals.</p>
        </div>

        <div class="popup-right">
            <form action="<?php echo htmlspecialchars($dpAction, ENT_QUOTES, "UTF-8"); ?>" method="POST" id="donationForm">
                <?php if ($dpCsrf !== ""): ?>
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($dpCsrf, ENT_QUOTES, "UTF-8"); ?>">
                <?php endif; ?>

                <div class="form-header">
                    <img src="pop-up/secure-icon.png" alt="Secure Icon" class="secure-icon">
                    <h3 style="color: black;">Secure donation</h3>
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
                    <input type="email" name="emailAddress" placeholder="Email Address" class="custom-amount" maxlength="100"
                           value="<?php echo htmlspecialchars($dpEmail, ENT_QUOTES, "UTF-8"); ?>" required>
                </div>
                <div class="input-container">
                    <select name="paymentMethod" class="custom-amount" required>
                        <option value="" disabled selected>Payment Method</option>
                        <?php foreach ($DONATION_METHODS as $dpMethod): ?>
                            <option value="<?php echo htmlspecialchars($dpMethod, ENT_QUOTES, "UTF-8"); ?>"><?php echo htmlspecialchars($dpMethod, ENT_QUOTES, "UTF-8"); ?></option>
                        <?php endforeach; ?>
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
    var btn  = document.getElementById("donate-submit");
    if (btn.disabled) {
        return false;
    }
    if (form.reportValidity()) {
        btn.disabled = true;   /* stop double submits */
        form.submit();
    }
    return false;
}

(function () {
    function initDonatePopup() {
        var modal = document.getElementById("donateModal");
        var amountBtns = document.querySelectorAll("#donateModal .amount-btn");
        var donationInput = document.getElementById("donation-input");
        var isCustom = document.getElementById("is-custom");
        var donationType = document.getElementById("donation-type");
        if (!modal) { return; }

        document.querySelectorAll(<?php echo json_encode($dpTriggers); ?>).forEach(function (btn) {
            btn.addEventListener("click", function (e) {
                e.preventDefault();
                modal.classList.add("active");
            });
        });

        modal.addEventListener("click", function (e) {
            if (e.target === modal) { modal.classList.remove("active"); }
        });

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") { modal.classList.remove("active"); }
        });

        amountBtns.forEach(function (btn) {
            btn.addEventListener("click", function () {
                amountBtns.forEach(function (b) { b.classList.remove("active"); });
                btn.classList.add("active");
                donationInput.value = "₱ " + Number(btn.getAttribute("data-amount")).toLocaleString();
                isCustom.value = "0";
            });
        });

        donationInput.addEventListener("focus", function () {
            amountBtns.forEach(function (b) { b.classList.remove("active"); });
            donationInput.value = "";
        });

        donationInput.addEventListener("input", function () {
            isCustom.value = "1";
        });

        document.querySelectorAll("#donateModal .type-btn").forEach(function (btn) {
            btn.addEventListener("click", function () {
                document.querySelectorAll("#donateModal .type-btn").forEach(function (b) { b.classList.remove("active"); });
                btn.classList.add("active");
                donationType.value = btn.getAttribute("data-type");
            });
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initDonatePopup);
    } else {
        initDonatePopup();
    }
})();
</script>