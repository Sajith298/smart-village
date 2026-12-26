<?php

session_start();

require_once "db.php";

$error = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {

        $error = "Please enter your email and password.";

    } else {

        // Find user by email

        $stmt = $conn->prepare(
            "SELECT id, name, password, role, status, user_code
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $stmt->bind_result(
            $userId,
            $userName,
            $hashedPassword,
            $userRole,
            $userStatus,
            $userCode
        );

        if ($stmt->fetch()) {

            $stmt->close();

            // Verify password

            if (password_verify($password, $hashedPassword)) {

                // Check account status

                if ($userStatus === "active") {

                    // Create secure session

                    session_regenerate_id(true);

                    $_SESSION["user_id"] = $userId;
                    $_SESSION["user_name"] = $userName;
                    $_SESSION["user_email"] = $email;
                    $_SESSION["user_role"] = strtolower(trim((string)$userRole));
                    $_SESSION["user_code"] = $userCode;

                    // Redirect to dashboard

                    header("Location: dashboard.php");
                    exit();

                } else {

                    $error = "Your account is inactive. Please contact the administrator.";

                }

            } else {

                $error = "Invalid email address or password.";

            }

        } else {

            $stmt->close();

            $error = "Invalid email address or password.";

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Smart Village</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <div class="auth-container">

        <!-- Branding Section -->

        <div class="brand-section">

            <div class="brand-logo">SV</div>

            <h1>SMART <span>VILLAGE</span></h1>

            <p>Digital Panchayat – Smart Living, Better Future.</p>

            <div class="brand-info">

                <h2>Building a Smarter Tomorrow.</h2>

                <p>
                    Connecting communities through intelligent
                    technology and digital services.
                </p>

            </div>

        </div>


        <!-- Login Form Section -->

        <div class="form-section">

            <div class="form-card">

                <h2>Welcome Back!</h2>

                <p>Sign in to access your account.</p>


                <?php if ($error !== ""): ?>

                    <p style="color: #ef4444; margin: 12px 0;">
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                <?php endif; ?>


                <form method="POST" action="">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter your email"
                        value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >

                    <label>Password</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >

                    <button type="submit">
                        Sign In →
                    </button>

                </form>

                <p class="form-bottom">
                    Don't have an account?
                    <a href="register.php">Create Account</a>
                </p>

            </div>

        </div>

    </div>

    <script src="assets/js/script.js"></script>

</body>
</html>