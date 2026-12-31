<?php
require_once __DIR__ . '/account_helpers.php';
$errorMessage = '';
$createdUserId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $dateOfBirth = is_string($_POST['date_of_birth'] ?? null) ? trim($_POST['date_of_birth']) : '';
    $nid = is_string($_POST['nid'] ?? null) ? trim($_POST['nid']) : '';
    $isLender = isset($_POST['is_lender']) ? 1 : 0;
    $isBorrower = isset($_POST['is_borrower']) ? 1 : 0;

    $birthDate = DateTime::createFromFormat('!Y-m-d', $dateOfBirth);
    $validBirthDate = $birthDate && $birthDate->format('Y-m-d') === $dateOfBirth;
    $isAdult = valid_adult_birth_date($dateOfBirth);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Enter a valid email address.';
    } elseif ($phone === '' || strlen($phone) > 20 || $nid === '' || strlen($nid) > 20 || strlen($email) > 100 || $password === '') {
        $errorMessage = 'Complete all required fields.';
    } elseif (!$isAdult) {
        $errorMessage = 'You must be at least 18 years old to create an account.';
    } elseif (!$isLender && !$isBorrower) {
        $errorMessage = 'Choose at least one account role.';
    } else {
        require __DIR__ . '/DBconnect.php';
        $stmt = $conn->prepare('INSERT INTO `End_User` (`phone`, `password`, `email`, `Data_of_Birth`, `NID`, `is_lender`, `is_borrower`) VALUES (?, ?, ?, ?, ?, ?, ?)');
        if ($stmt) {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt->bind_param('sssssii', $phone, $passwordHash, $email, $dateOfBirth, $nid, $isLender, $isBorrower);
            try {
            if ($stmt->execute()) {
                $createdUserId = $conn->insert_id;
            } elseif ($stmt->errno === 1062) {
                $errorMessage = 'That phone number, email, or NID is already registered.';
            } else {
                $errorMessage = 'We could not create your account. Please try again.';
            }
            } catch (mysqli_sql_exception $e) {
                $errorMessage = $e->getCode() === 1062 ? 'That phone number, email, or NID is already registered.' : 'We could not create your account. Please try again.';
            }
            $stmt->close();
        } else {
            $errorMessage = 'We could not prepare your account. Please try again.';
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create account | FundPeer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body class="home_page">
    <main class="landing_main app_main">
        <section class="signin_card">
            <?php if ($createdUserId !== null): ?>
                <div class="signin_intro"><span class="signin_icon" aria-hidden="true">✓</span><div><h1>Account created</h1><p>Your End user ID is U-<?php echo (int) $createdUserId; ?>. Select End user and enter the numeric ID to sign in.</p></div></div>
                <a class="primary_action" href="index.php#signin">Go to sign in <span aria-hidden="true">→</span></a>
            <?php else: ?>
                <div class="signin_intro"><span class="signin_icon" aria-hidden="true">+</span><div><h1>Create your account</h1><p>Enter your details to join FundPeer.</p></div></div>
                <?php if ($errorMessage !== ''): ?><p class="form_message" role="alert"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                <form class="stacked_form" method="post" action="signup.php">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" autocomplete="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required>
                    <label for="phone">Phone number</label>
                    <input id="phone" name="phone" type="tel" autocomplete="tel" required value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <label for="date_of_birth">Date of birth</label>
                    <input id="date_of_birth" name="date_of_birth" type="date" required value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <label for="nid">National ID (NID)</label>
                    <input id="nid" name="nid" type="text" required value="<?php echo htmlspecialchars($_POST['nid'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <fieldset class="role_choices">
                        <legend>Account role (choose at least one)</legend>
                        <label><input type="checkbox" name="is_borrower" value="1" <?php echo isset($_POST['is_borrower']) ? 'checked' : ''; ?>> Borrower</label>
                        <label><input type="checkbox" name="is_lender" value="1" <?php echo isset($_POST['is_lender']) ? 'checked' : ''; ?>> Lender</label>
                    </fieldset>
                    <button class="signin_button" type="submit">Create account <span aria-hidden="true">→</span></button>
                </form>
            <?php endif; ?>
            <p class="signup_prompt"><a href="index.php#signin">Back to sign in</a></p>
        </section>
    </main>
</body>
</html>
