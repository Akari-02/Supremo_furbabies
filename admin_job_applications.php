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

$sql = "SELECT * FROM jobapplication ORDER BY jobApplication_Num DESC";
$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Error retrieving job applications: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Job Applications | Supremo Furbabies</title>
</head>
<body>

    <h1>Job Applications</h1>

    <table border="1" cellpadding="8" cellspacing="0">
        <tr>
            <th>Application No.</th>
            <th>Full Name</th>
            <th>Email</th>
            <th>Phone Number</th>
            <th>Why Join?</th>
            <th>Relevant Experience</th>
            <th>Preferred Position</th>
            <th>Work Schedule</th>
            <th>Previous Work Experience</th>
        </tr>

        <?php while ($row = mysqli_fetch_assoc($result)) { ?>
            <tr>
                <td><?= htmlspecialchars($row['jobApplication_Num']) ?></td>
                <td><?= htmlspecialchars($row['fullName']) ?></td>
                <td><?= htmlspecialchars($row['emailAddress']) ?></td>
                <td><?= htmlspecialchars($row['phoneNumber']) ?></td>
                <td><?= htmlspecialchars($row['whyJoin']) ?></td>
                <td><?= htmlspecialchars($row['relevantExperiece']) ?></td>
                <td><?= htmlspecialchars($row['prefferedPosition']) ?></td>
                <td><?= htmlspecialchars($row['workSchedule'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['previousWorkExperience'] ?? '') ?></td>
            </tr>
        <?php } ?>
    </table>

    <p><a href="admin_getinvolved.php">Back to Get Involved</a></p>

</body>
</html>

<?php
mysqli_close($conn);
?>