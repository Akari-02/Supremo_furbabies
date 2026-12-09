```php
<?php
session_start();

$servername = "localhost";
$username = "supremo";
$password = "";
$dbname = "db_supremo";

$conn = mysqli_connect($servername, $username, $password, $dbname);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

$sql = "SELECT * FROM sponsorregistration
        ORDER BY sponsorRegistration_Num DESC";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Error retrieving sponsor registrations: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sponsor Registrations | Supremo Furbabies</title>
</head>
<body>

    <h1>Sponsor Registrations</h1>

    <table border="1" cellpadding="8" cellspacing="0">
        <tr>
            <th>Registration No.</th>
            <th>Full Name</th>
            <th>Email Address</th>
            <th>Phone Number</th>
            <th>Why Join?</th>
            <th>Monthly Sponsorship</th>
            <th>Donation Method</th>
            <th>Preferred Rescue</th>
            <th>Company Name</th>
        </tr>

        <?php while ($row = mysqli_fetch_assoc($result)) { ?>
            <tr>
                <td><?= htmlspecialchars($row['sponsorRegistration_Num']) ?></td>
                <td><?= htmlspecialchars($row['fullName']) ?></td>
                <td><?= htmlspecialchars($row['emailAddress']) ?></td>
                <td><?= htmlspecialchars($row['phoneNumber']) ?></td>
                <td><?= htmlspecialchars($row['whyJoin']) ?></td>
                <td>₱<?= htmlspecialchars($row['monthlySponsorship']) ?></td>
                <td><?= htmlspecialchars($row['donationMethod']) ?></td>
                <td><?= htmlspecialchars($row['prefferedRescue'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['companyName'] ?? '') ?></td>
            </tr>
        <?php } ?>
    </table>

    <p><a href="admin_getinvolved.php">Back to Get Involved</a></p>

</body>
</html>

<?php
mysqli_close($conn);
?>