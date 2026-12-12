<?php
require_once __DIR__ . '/../includes/auth.php';
session_start();
include '../includes/db.php';

$campus = strtoupper(trim($_POST['campus'] ?? 'TED'));
if (!in_array($campus, ['TED', 'BED'], true)) {
    $_SESSION['error'] = "Invalid campus selection.";
    header("Location: ../pages/rooms_inventory.php");
    exit;
}
$rooms_page = $campus === 'BED'
    ? "../pages/rooms_inventory_bed.php"
    : "../pages/rooms_inventory.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect and sanitize input
    $room_id = intval($_POST['room_id'] ?? 0);
    $building_name = trim($_POST['building_name'] ?? '');
    $room_number = trim($_POST['room_number'] ?? '');
    $floor = trim($_POST['floor'] ?? '');
    $fluorescent_light = intval($_POST['fluorescent_light'] ?? 0);
    $electric_fans_wall = intval($_POST['electric_fans_wall'] ?? 0);
    $ceiling = intval($_POST['ceiling'] ?? 0);
    $chairs_mono = intval($_POST['chairs_mono'] ?? 0);
    $steel = intval($_POST['steel'] ?? 0);
    $plastic_mini = intval($_POST['plastic_mini'] ?? 0);
    $teacher_table = intval($_POST['teacher_table'] ?? 0);
    $black_whiteboard = intval($_POST['black_whiteboard'] ?? 0);
    $platform = intval($_POST['platform'] ?? 0);
    $tv = intval($_POST['tv'] ?? 0);

    // Validation
    if ($room_id <= 0) {
        $_SESSION['error'] = "Invalid room ID.";
        header("Location: $rooms_page");
        exit;
    }

    if (empty($building_name) || empty($room_number) || empty($floor)) {
        $_SESSION['error'] = "Please fill in all required fields: Building Name, Room Number, and Floor.";
        header("Location: $rooms_page");
        exit;
    }

    // Validate floor value
    if (!in_array($floor, ['R', 'N', 'O'])) {
        $_SESSION['error'] = "Invalid floor selection.";
        header("Location: $rooms_page");
        exit;
    }

    // Check if room already exists (excluding current room)
    $check_stmt = $conn->prepare("SELECT id FROM rooms_inventory WHERE campus = ? AND building_name = ? AND room_number = ? AND id != ?");
    $check_stmt->bind_param("sssi", $campus, $building_name, $room_number, $room_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows > 0) {
        $check_stmt->close();
        $_SESSION['error'] = "Room already exists: $building_name - Room $room_number";
        header("Location: $rooms_page");
        exit;
    }
    $check_stmt->close();

    // Update the room in the database
    $stmt = $conn->prepare("
        UPDATE rooms_inventory 
        SET building_name = ?, room_number = ?, floor = ?, 
            fluorescent_light = ?, electric_fans_wall = ?, ceiling = ?, 
            chairs_mono = ?, steel = ?, plastic_mini = ?, teacher_table = ?, 
            black_whiteboard = ?, platform = ?, tv = ?
        WHERE id = ? AND campus = ?
    ");
    
    $stmt->bind_param("sssiiiiiiiiiiis",
        $building_name, $room_number, $floor, $fluorescent_light, $electric_fans_wall, 
        $ceiling, $chairs_mono, $steel, $plastic_mini, $teacher_table, 
        $black_whiteboard, $platform, $tv, $room_id, $campus
    );

    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            $_SESSION['message'] = "Room '$building_name - Room $room_number' has been updated successfully.";
        } else {
            $_SESSION['error'] = "No changes were made to the room.";
        }
    } else {
        $_SESSION['error'] = "Error updating room: " . $conn->error;
    }

    $stmt->close();
} else {
    $_SESSION['error'] = "Invalid request method.";
}

header("Location: $rooms_page");
exit;
?>

