<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if (!in_array($_SESSION["user_role"], ["developer", "admin"], true)) {
    header("Location: emergency.php");
    exit();
}

require_once "db.php";

// Get Contact ID
$contactId = (int)($_GET["id"] ?? 0);

if ($contactId <= 0) {
    header("Location: emergency.php");
    exit();
}

// Fetch Existing Contact
$stmt = $conn->prepare("
    SELECT id, service_name, description, phone, icon
    FROM emergency_contacts
    WHERE id = ?
");

$stmt->bind_param("i", $contactId);
$stmt->execute();

$result = $stmt->get_result();
$contact = $result->fetch_assoc();

$stmt->close();

if (!$contact) {
    header("Location: emergency.php");
    exit();
}

// Available Icons
$icons = [
    "🚔" => "Police Station",
    "🏥" => "Hospital",
    "🚒" => "Fire & Rescue",
    "🚑" => "Ambulance",
    "🏛️" => "Panchayat Office",
    "📞" => "Emergency Helpline",
    "⚡" => "Electricity",
    "💧" => "Water Supply",
    "🌳" => "Disaster Management",
    "🛣️" => "Road Services",
    "🩺" => "Medical Services",
    "🛡️" => "Security"
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Emergency Contact | Smart Village</title>

    <link rel="stylesheet"
          href="assets/css/dashboard.css">

    <style>

        .edit-container {
            max-width: 650px;
            margin: 35px auto;
            padding: 28px;
            background: #111d35;
            border: 1px solid #243653;
            border-radius: 15px;
        }

        .edit-container h2 {
            color: #22d3ee;
            margin-bottom: 25px;
        }

        .edit-container label {
            display: block;
            color: #cbd5e1;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .edit-container input,
        .edit-container textarea,
        .edit-container select {
            width: 100%;
            padding: 12px;
            margin-bottom: 20px;
            background: #0b162b;
            border: 1px solid #243653;
            border-radius: 8px;
            color: #ffffff;
            box-sizing: border-box;
            font-size: 14px;
            outline: none;
        }

        .edit-container input:focus,
        .edit-container textarea:focus,
        .edit-container select:focus {
            border-color: #22d3ee;
        }

        .edit-container textarea {
            min-height: 110px;
            resize: vertical;
        }

        .edit-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 10px;
        }

        .update-btn {
            padding: 12px 22px;
            background: #0891b2;
            color: #ffffff;
            border: 1px solid #0891b2;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: 0.3s;
        }

        .update-btn:hover {
            background: #0e7490;
            border-color: #0e7490;
            transform: translateY(-2px);
        }

        .cancel-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 22px;
            background: #334155;
            color: #ffffff;
            text-decoration: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            transition: 0.3s;
        }

        .cancel-btn:hover {
            background: #475569;
        }

        @media (max-width: 600px) {

            .edit-container {
                margin: 20px 10px;
                padding: 20px;
            }

            .edit-actions {
                flex-direction: column;
            }

            .update-btn,
            .cancel-btn {
                width: 100%;
                box-sizing: border-box;
            }

        }

    </style>

</head>

<body>

<div class="dashboard-container">

    <main class="main-content">

        <!-- HEADER -->

        <header class="top-header">

            <div>
                <h1>Edit Emergency Contact</h1>
                <p>Update emergency service information</p>
            </div>

        </header>


        <!-- EDIT FORM -->

        <section class="edit-container">

            <h2>✏️ Edit Contact Details</h2>

            <form method="POST"
                  action="emergency.php">

                <input type="hidden"
                       name="contact_id"
                       value="<?php echo (int)$contact["id"]; ?>">


                <!-- SERVICE NAME -->

                <label>Service Name</label>

                <input type="text"
                       name="service_name"
                       maxlength="150"
                       value="<?php echo htmlspecialchars($contact["service_name"], ENT_QUOTES, "UTF-8"); ?>"
                       placeholder="Enter service name"
                       required>


                <!-- DESCRIPTION -->

                <label>Description</label>

                <textarea name="description"
                          placeholder="Enter service description"
                          required><?php echo htmlspecialchars($contact["description"], ENT_QUOTES, "UTF-8"); ?></textarea>


                <!-- PHONE NUMBER -->

                <label>Phone Number</label>

                <input type="tel"
                       name="phone"
                       maxlength="20"
                       value="<?php echo htmlspecialchars($contact["phone"], ENT_QUOTES, "UTF-8"); ?>"
                       placeholder="Enter contact number"
                       required>


                <!-- SERVICE ICON -->

                <label>Choose Service Icon</label>

                <select name="icon" required>

                    <?php if (!isset($icons[$contact["icon"]])): ?>

                        <option value="<?php echo htmlspecialchars($contact["icon"], ENT_QUOTES, "UTF-8"); ?>" selected>
                            <?php echo htmlspecialchars($contact["icon"], ENT_QUOTES, "UTF-8"); ?> Current Icon
                        </option>

                    <?php endif; ?>

                    <?php foreach ($icons as $emoji => $label): ?>

                        <option
                            value="<?php echo htmlspecialchars($emoji, ENT_QUOTES, "UTF-8"); ?>"
                            <?php echo ($contact["icon"] === $emoji) ? "selected" : ""; ?>>

                            <?php echo $emoji . " " . $label; ?>

                        </option>

                    <?php endforeach; ?>

                </select>


                <!-- BUTTONS -->

                <div class="edit-actions">

                    <button type="submit"
                            name="update_contact"
                            value="1"
                            class="update-btn">

                        ✓ Update Contact

                    </button>

                    <a href="emergency.php"
                       class="cancel-btn">

                        Cancel

                    </a>

                </div>

            </form>

        </section>

    </main>

</div>

</body>
</html>