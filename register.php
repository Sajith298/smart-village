<?php

require_once "db.php";

$error = "";
$success = "";

$fullname = "";
$email = "";
$phone = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullname = trim($_POST["fullname"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    // Validate fields

    if ($fullname === "" || $email === "" || $phone === "" ||
        $password === "" || $confirmPassword === "") {

        $error = "Please fill in all fields.";

    } elseif (strlen($fullname) > 100) {

        $error = "Full name is too long.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif (strlen($email) > 150) {

        $error = "Email address is too long.";

    } elseif (!preg_match("/^[0-9]{10}$/", $phone)) {

        $error = "Enter a valid 10-digit phone number.";

    } elseif (strlen($password) < 8) {

        $error = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirmPassword) {

        $error = "Passwords do not match.";

    } else {

        try {

            // Check duplicate email

            $check = $conn->prepare(
                "SELECT id FROM users WHERE email = ?"
            );

            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {

                $error = "This email address is already registered.";

            } else {

                $check->close();

                // Secure password hashing

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Begin database transaction

                $conn->begin_transaction();

                // Insert user account

                $role = "user";
                $status = "active";

                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (name, email, password, role, status)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "sssss",
                    $fullname,
                    $email,
                    $hashedPassword,
                    $role,
                    $status
                );

                $stmt->execute();

                // Get newly created user ID

                $userId = $conn->insert_id;

                // Insert profile information

                $villageName = null;

                $profile = $conn->prepare(
                    "INSERT INTO user_profiles
                    (user_id, phone, village_name)
                    VALUES (?, ?, ?)"
                );

                $profile->bind_param(
                    "iss",
                    $userId,
                    $phone,
                    $villageName
                );

                $profile->execute();

                // Complete transaction

                $conn->commit();

                $success = "Account created successfully! You can now sign in.";

                // Clear form values

                $fullname = "";
                $email = "";
                $phone = "";

                $stmt->close();
                $profile->close();

            }

           

        } catch (Exception $e) {

            $conn->rollback();

            $error = "Registration failed. Please try again.";

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Smart Village</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <div class="auth-container">

        <!-- BRANDING SECTION -->

        <div class="brand-section">

            <div class="brand-logo">SV</div>

            <h1>SMART <span>VILLAGE</span></h1>

            <p>Digital Panchayat – Smart Living, Better Future.</p>

            <div class="brand-info">

                <h2>Join the Digital Community.</h2>

                <p>
                    Experience smarter services,
                    better connectivity and digital governance.
                </p>

            </div>

        </div>


        <!-- REGISTRATION SECTION -->

        <div class="form-section">

            <div class="form-card register-card">

                <h2>Create Account</h2>

                <p>Register to access Smart Village services.</p>

                <?php if ($error !== ""): ?>

                    <p style="color: #ef4444; margin: 12px 0;">
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                <?php endif; ?>


                <?php if ($success !== ""): ?>

                    <p style="color: #22c55e; margin: 12px 0;">
                        <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                <?php endif; ?>


                <form id="registerForm" method="POST" action="">

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="fullname"
                        placeholder="Enter your full name"
                        maxlength="100"
                        value="<?= htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter your email"
                        maxlength="150"
                        value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >

                    <label>Phone Number</label>

                    <input
                        type="tel"
                        name="phone"
                        placeholder="Enter 10-digit phone number"
                        pattern="[0-9]{10}"
                        maxlength="10"
                        value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >

                    <label>Password</label>

                    <input
                        type="password"
                        id="registerPassword"
                        name="password"
                        placeholder="Create a password"
                        minlength="8"
                        required
                    >

                    <label>Confirm Password</label>

                    <input
                        type="password"
                        id="confirmPassword"
                        name="confirm_password"
                        placeholder="Confirm your password"
                        minlength="8"
                        required
                    >

                    <button type="submit">
                        Create Account →
                    </button>

                </form>

                <p class="form-bottom">
                    Already have an account?
                    <a href="login.php">Sign In</a>
                </p>

            </div>

        </div>

    </div>

    <script src="assets/js/script.js"></script>

</body>
</html>