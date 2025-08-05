<?php
session_start();

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$conn = new mysqli("localhost", "root", "", "hostel_system");

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Admin authentication check - Secure admin-only access
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$message = '';
$message_type = '';

// Handle CREATE - Create new booking
if (isset($_POST['create_booking'])) {
    $student_id = trim($_POST['new_student_id']);
    $full_name = trim($_POST['new_full_name']);
    $email = trim($_POST['new_email']);
    $gender = $_POST['new_gender'];
    $department = trim($_POST['new_department']);
    $year = intval($_POST['new_year']);
    $room_number = trim($_POST['new_room_number']);
    
    // Validate inputs
    if (empty($student_id) || empty($full_name) || empty($email) || empty($gender) || 
        empty($department) || empty($year) || empty($room_number)) {
        $message = "All fields are required!";
        $message_type = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address!";
        $message_type = 'error';
    } else {
        // Check if user already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR student_id = ?");
        $stmt->bind_param("ss", $email, $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $message = "User with this email or student ID already exists!";
            $message_type = 'error';
        } else {
            // Create new user
            $password = password_hash('default123', PASSWORD_DEFAULT); // Default password
            $role = 'student';
            
            $stmt = $conn->prepare("INSERT INTO users (role, student_id, full_name, email, password, department, gender, year) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssi", $role, $student_id, $full_name, $email, $password, $department, $gender, $year);
            
            if ($stmt->execute()) {
                $user_id = $conn->insert_id;
                
                // Create booking for the user
                $status = 'Pending';
                $stmt2 = $conn->prepare("INSERT INTO bookings (user_id, room_number, status) VALUES (?, ?, ?)");
                $stmt2->bind_param("iss", $user_id, $room_number, $status);
                
                if ($stmt2->execute()) {
                    $message = "New booking created successfully! User can login with email: $email and password: default123";
                    $message_type = 'success';
                } else {
                    $message = "Error creating booking: " . $stmt2->error;
                    $message_type = 'error';
                }
                $stmt2->close();
            } else {
                $message = "Error creating user: " . $stmt->error;
                $message_type = 'error';
            }
        }
        $stmt->close();
    }
}

// Handle CREATE - Create new user
if (isset($_POST['create_user'])) {
    $student_id = trim($_POST['new_user_student_id']);
    $full_name = trim($_POST['new_user_full_name']);
    $email = trim($_POST['new_user_email']);
    $password = $_POST['new_user_password'];
    $gender = $_POST['new_user_gender'];
    $department = trim($_POST['new_user_department']);
    $year = intval($_POST['new_user_year']);
    $role = $_POST['new_user_role'];
    
    // Validate inputs
    if (empty($student_id) || empty($full_name) || empty($email) || empty($password) || 
        empty($gender) || empty($department) || empty($year) || empty($role)) {
        $message = "All fields are required!";
        $message_type = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address!";
        $message_type = 'error';
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long!";
        $message_type = 'error';
    } else {
        // Check if user already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR student_id = ?");
        $stmt->bind_param("ss", $email, $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $message = "User with this email or student ID already exists!";
            $message_type = 'error';
        } else {
            // Create new user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $conn->prepare("INSERT INTO users (role, student_id, full_name, email, password, department, gender, year) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssi", $role, $student_id, $full_name, $email, $hashed_password, $department, $gender, $year);
            
            if ($stmt->execute()) {
                $message = "New user created successfully! User can login with email: $email";
                $message_type = 'success';
            } else {
                $message = "Error creating user: " . $stmt->error;
                $message_type = 'error';
            }
        }
        $stmt->close();
    }
}

// Handle booking status update (approve/reject)
if (isset($_POST['action']) && isset($_POST['booking_id'])) {
    $booking_id = intval($_POST['booking_id']);
    $action = $_POST['action'];

    if ($action === 'approve' || $action === 'reject') {
        $new_status = ($action === 'approve') ? 'Approved' : 'Rejected';
        $stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $new_status, $booking_id);
        
        if ($stmt->execute()) {
            $message = "Booking " . ucfirst($action) . "ed successfully!";
            $message_type = 'success';
        } else {
            $message = "Error updating booking status: " . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }
}

// Handle DELETE - Delete booking
if (isset($_POST['delete_booking_id'])) {
    $booking_id = intval($_POST['delete_booking_id']);
    
    // First get booking details for confirmation
    $stmt = $conn->prepare("SELECT b.room_number, u.full_name FROM bookings b 
                           INNER JOIN users u ON b.user_id = u.id WHERE b.id = ?");
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    // Delete the booking
    $stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
    $stmt->bind_param("i", $booking_id);
    
    if ($stmt->execute()) {
        $message = "Booking for " . $booking['full_name'] . " (Room " . $booking['room_number'] . ") deleted successfully!";
        $message_type = 'success';
    } else {
        $message = "Error deleting booking: " . $stmt->error;
        $message_type = 'error';
    }
    $stmt->close();
}

// Handle DELETE - Delete user
if (isset($_POST['delete_user_id'])) {
    $user_id = intval($_POST['delete_user_id']);
    
    // First get user details for confirmation
    $stmt = $conn->prepare("SELECT full_name, email FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    
    // Delete user's bookings first (due to foreign key constraint)
    $stmt = $conn->prepare("DELETE FROM bookings WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();
    
    // Delete the user
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        $message = "User " . $user['full_name'] . " (" . $user['email'] . ") and all their bookings deleted successfully!";
        $message_type = 'success';
    } else {
        $message = "Error deleting user: " . $stmt->error;
        $message_type = 'error';
    }
    $stmt->close();
}

// FIXED: Handle booking edit - Now properly updates all booking fields
if (isset($_POST['edit_booking_id'])) {
    $booking_id = intval($_POST['edit_booking_id']);
    $new_room = trim($_POST['edit_room_number']);
    $new_full_name = trim($_POST['edit_full_name']);
    $new_email = trim($_POST['edit_email']);
    $new_student_id = trim($_POST['edit_student_id']);
    $new_gender = $_POST['edit_gender'];
    $new_department = trim($_POST['edit_department']);
    $new_year = intval($_POST['edit_year']);
    $new_status = $_POST['edit_status'];

    // Validate inputs
    if (empty($new_room) || empty($new_full_name) || empty($new_email) || empty($new_student_id) || 
        empty($new_gender) || empty($new_department) || empty($new_year) || empty($new_status)) {
        $message = "All fields are required!";
        $message_type = 'error';
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address!";
        $message_type = 'error';
    } else {
        // Get user_id from booking
        $stmt = $conn->prepare("SELECT user_id FROM bookings WHERE id = ?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $booking_data = $result->fetch_assoc();
        $user_id = $booking_data['user_id'];
        $stmt->close();

        // Check if email or student_id conflicts with other users
        $stmt = $conn->prepare("SELECT id FROM users WHERE (email = ? OR student_id = ?) AND id != ?");
        $stmt->bind_param("ssi", $new_email, $new_student_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $message = "Email or Student ID already exists for another user!";
            $message_type = 'error';
        } else {
            $stmt->close();
            
            // Update booking
            $stmt = $conn->prepare("UPDATE bookings SET room_number = ?, status = ? WHERE id = ?");
            $stmt->bind_param("ssi", $new_room, $new_status, $booking_id);
            $booking_updated = $stmt->execute();
            $stmt->close();

            // Update user details
            $stmt = $conn->prepare("UPDATE users SET student_id = ?, full_name = ?, email = ?, gender = ?, department = ?, year = ? WHERE id = ?");
            $stmt->bind_param("sssssii", $new_student_id, $new_full_name, $new_email, $new_gender, $new_department, $new_year, $user_id);
            $user_updated = $stmt->execute();
            $stmt->close();
            
            if ($booking_updated && $user_updated) {
                $message = "Booking updated successfully!";
                $message_type = 'success';
            } else {
                $message = "Error updating booking: " . $conn->error;
                $message_type = 'error';
            }
        }
    }
}

// Handle user edit
if (isset($_POST['edit_user_id'])) {
    $user_id = intval($_POST['edit_user_id']);
    $new_student_id = trim($_POST['edit_user_student_id']);
    $new_full_name = trim($_POST['edit_user_full_name']);
    $new_email = trim($_POST['edit_user_email']);
    $new_gender = $_POST['edit_user_gender'];
    $new_department = trim($_POST['edit_user_department']);
    $new_year = intval($_POST['edit_user_year']);
    $new_role = $_POST['edit_user_role'];

    // Validate inputs
    if (empty($new_student_id) || empty($new_full_name) || empty($new_email) || 
        empty($new_gender) || empty($new_department) || empty($new_year) || empty($new_role)) {
        $message = "All fields are required!";
        $message_type = 'error';
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address!";
        $message_type = 'error';
    } else {
        // Check if email or student_id already exists for another user
        $stmt = $conn->prepare("SELECT id FROM users WHERE (email = ? OR student_id = ?) AND id != ?");
        $stmt->bind_param("ssi", $new_email, $new_student_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $message = "Email or Student ID already exists for another user!";
            $message_type = 'error';
        } else {
            $stmt->close();
            $stmt = $conn->prepare("UPDATE users SET student_id = ?, full_name = ?, email = ?, gender = ?, department = ?, year = ?, role = ? WHERE id = ?");
            $stmt->bind_param("sssssssi", $new_student_id, $new_full_name, $new_email, $new_gender, $new_department, $new_year, $new_role, $user_id);
            
            if ($stmt->execute()) {
                $message = "User updated successfully!";
                $message_type = 'success';
            } else {
                $message = "Error updating user: " . $stmt->error;
                $message_type = 'error';
            }
        }
        $stmt->close();
    }
}

// Handle room edit
if (isset($_POST['edit_room_number']) && isset($_POST['new_room_number'])) {
    $old_room_number = trim($_POST['edit_room_number']);
    $new_room_number = trim($_POST['new_room_number']);
    $new_type = $_POST['new_room_type'];
    $new_capacity = intval($_POST['new_room_capacity']);
    $new_status = $_POST['new_room_status'];

    // Validate inputs
    if (empty($new_room_number) || empty($new_type) || empty($new_capacity) || empty($new_status)) {
        $message = "All fields are required!";
        $message_type = 'error';
    } else {
        // Check if new room number already exists (if room number is being changed)
        if ($old_room_number !== $new_room_number) {
            $stmt = $conn->prepare("SELECT room_number FROM rooms WHERE room_number = ?");
            $stmt->bind_param("s", $new_room_number);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $message = "Room with this number already exists!";
                $message_type = 'error';
                $stmt->close();
            } else {
                $stmt->close();
                // Update room and any related bookings
                $stmt = $conn->prepare("UPDATE rooms SET room_number = ?, type = ?, capacity = ?, status = ? WHERE room_number = ?");
                $stmt->bind_param("ssiss", $new_room_number, $new_type, $new_capacity, $new_status, $old_room_number);
                
                if ($stmt->execute()) {
                    // Update bookings that reference this room
                    $stmt2 = $conn->prepare("UPDATE bookings SET room_number = ? WHERE room_number = ?");
                    $stmt2->bind_param("ss", $new_room_number, $old_room_number);
                    $stmt2->execute();
                    $stmt2->close();
                    
                    $message = "Room updated successfully!";
                    $message_type = 'success';
                } else {
                    $message = "Error updating room: " . $stmt->error;
                    $message_type = 'error';
                }
                $stmt->close();
            }
        } else {
            // Room number not changed, just update other fields
            $stmt = $conn->prepare("UPDATE rooms SET type = ?, capacity = ?, status = ? WHERE room_number = ?");
            $stmt->bind_param("siss", $new_type, $new_capacity, $new_status, $old_room_number);
            
            if ($stmt->execute()) {
                $message = "Room updated successfully!";
                $message_type = 'success';
            } else {
                $message = "Error updating room: " . $stmt->error;
                $message_type = 'error';
            }
            $stmt->close();
        }
    }
}

// Handle room delete
if (isset($_POST['delete_room_number'])) {
    $room_number = trim($_POST['delete_room_number']);
    
    // First check if room has active bookings
    $stmt = $conn->prepare("SELECT COUNT(*) as booking_count FROM bookings WHERE room_number = ?");
    $stmt->bind_param("s", $room_number);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking_data = $result->fetch_assoc();
    $stmt->close();
    
    if ($booking_data['booking_count'] > 0) {
        $message = "Cannot delete room $room_number - it has active bookings. Please remove bookings first.";
        $message_type = 'error';
    } else {
        // Delete the room
        $stmt = $conn->prepare("DELETE FROM rooms WHERE room_number = ?");
        $stmt->bind_param("s", $room_number);
        
        if ($stmt->execute()) {
            $message = "Room " . $room_number . " deleted successfully!";
            $message_type = 'success';
        } else {
            $message = "Error deleting room: " . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }
}

// Handle CREATE - Create new room
if (isset($_POST['create_room'])) {
    $room_number = trim($_POST['new_room_number']);
    $type = $_POST['new_room_type'];
    $capacity = intval($_POST['new_room_capacity']);
    $status = $_POST['new_room_status'];
    
    // Validate inputs
    if (empty($room_number) || empty($type) || empty($capacity) || empty($status)) {
        $message = "All fields are required!";
        $message_type = 'error';
    } else {
        // Check if room already exists
        $stmt = $conn->prepare("SELECT room_number FROM rooms WHERE room_number = ?");
        $stmt->bind_param("s", $room_number);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $message = "Room with this number already exists!";
            $message_type = 'error';
        } else {
            // Create new room
            $stmt = $conn->prepare("INSERT INTO rooms (room_number, type, capacity, status) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssis", $room_number, $type, $capacity, $status);
            
            if ($stmt->execute()) {
                $message = "New room created successfully!";
                $message_type = 'success';
            } else {
                $message = "Error creating room: " . $stmt->error;
                $message_type = 'error';
            }
        }
        $stmt->close();
    }
}

// Fetch all rooms with their status - READ functionality for rooms
$rooms_sql = "SELECT room_number, type, capacity, status FROM rooms ORDER BY room_number";
$rooms_result = $conn->query($rooms_sql);

// FIXED: Fetch all bookings with complete user info including email and student_id
$bookings_sql = "SELECT bookings.id AS booking_id, users.id AS user_id, users.student_id, users.full_name, 
                        users.email, users.gender, users.department, users.year, bookings.room_number, 
                        bookings.status, bookings.created_at
                 FROM bookings 
                 INNER JOIN users ON bookings.user_id = users.id
                 ORDER BY bookings.created_at DESC";
$bookings_result = $conn->query($bookings_sql);

// FIXED: Fetch all users for user management - ensuring all users are displayed
$users_sql = "SELECT id, student_id, full_name, email, department, gender, year, role, created_at 
              FROM users ORDER BY created_at DESC";
$users_result = $conn->query($users_sql);

// Get available rooms for booking creation
$available_rooms_sql = "SELECT room_number, type, capacity, status FROM rooms WHERE status = 'Available'";
$available_rooms_result = $conn->query($available_rooms_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Panel - Manage Bookings & Users</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Poppins', sans-serif;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      min-height: 100vh;
      color: #333;
    }
    header {
      background: rgba(255, 255, 255, 0.1);
      backdrop-filter: blur(10px);
      padding: 1rem 2rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
    }
    header .logo-button {
      font-size: 1.8rem;
      font-weight: 600;
      color: white;
      background: none;
      border: none;
      cursor: pointer;
      text-decoration: none;
      text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
    }
    nav a {
      color: white;
      text-decoration: none;
      margin-left: 1.5rem;
      font-weight: 500;
      transition: all 0.3s ease;
      padding: 0.5rem 1rem;
      border-radius: 25px;
    }
    nav a:hover {
      background: rgba(255, 255, 255, 0.2);
      transform: translateY(-2px);
    }
    .logout-btn {
      background: rgba(244, 67, 54, 0.8);
      color: white;
      border: none;
      padding: 0.5rem 1rem;
      border-radius: 25px;
      cursor: pointer;
      font-weight: 500;
      transition: all 0.3s ease;
    }
    .logout-btn:hover {
      background: rgba(244, 67, 54, 1);
      transform: translateY(-2px);
    }
    main {
      padding: 2rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: flex-start;
      min-height: calc(100vh - 140px);
    }
    .admin-container {
      background: rgba(255,255,255,0.95);
      padding: 2.5rem;
      border-radius: 20px;
      box-shadow: 0 20px 40px rgba(0,0,0,0.1);
      width: 100%;
      max-width: 1400px;
      margin: 0 auto;
    }
    .section-tabs {
      display: flex;
      margin-bottom: 2rem;
      border-bottom: 2px solid #e1e5e9;
    }
    .tab-btn {
      background: none;
      border: none;
      padding: 1rem 2rem;
      font-size: 1.1rem;
      font-weight: 600;
      color: #666;
      cursor: pointer;
      transition: all 0.3s ease;
      border-bottom: 3px solid transparent;
    }
    .tab-btn.active {
      color: #667eea;
      border-bottom-color: #667eea;
    }
    .tab-btn:hover {
      color: #667eea;
    }
    .tab-content {
      display: none;
    }
    .tab-content.active {
      display: block;
    }
    h2 {
      text-align: center;
      color: #667eea;
      margin-bottom: 2rem;
      font-size: 2rem;
      font-weight: 600;
    }
    .message {
      padding: 1rem;
      border-radius: 10px;
      margin-bottom: 2rem;
      text-align: center;
      font-weight: 500;
    }
    .message.success {
      background: linear-gradient(135deg, #4CAF50, #45a049);
      color: white;
      box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
    }
    .message.error {
      background: linear-gradient(135deg, #f44336, #d32f2f);
      color: white;
      box-shadow: 0 4px 15px rgba(244, 67, 54, 0.3);
    }
    .create-section {
      background: #f8f9fa;
      padding: 2rem;
      border-radius: 15px;
      margin-bottom: 2rem;
      border: 2px dashed #667eea;
    }
    .create-section h3 {
      color: #667eea;
      margin-bottom: 1.5rem;
      text-align: center;
    }
    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 1rem;
    }
    .form-group {
      margin-bottom: 1rem;
    }
    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
      color: #333;
    }
    input, select {
      width: 100%;
      padding: 0.75rem;
      font-size: 1rem;
      border: 2px solid #e1e5e9;
      border-radius: 8px;
      transition: all 0.3s ease;
    }
    input:focus, select:focus {
      outline: none;
      border-color: #667eea;
      box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
      transform: translateY(-2px);
    }
    .create-btn {
      background: linear-gradient(135deg, #4CAF50, #45a049);
      color: white;
      padding: 1rem 2rem;
      border: none;
      border-radius: 10px;
      font-size: 1.1rem;
      font-weight: 600;
      cursor: pointer;
      width: 100%;
      transition: all 0.3s ease;
    }
    .create-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 5px 15px rgba(76, 175, 80, 0.3);
    }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 2rem;
      background: white;
      border-radius: 10px;
      overflow: hidden;
      box-shadow: 0 4px 15px rgba(102, 126, 234, 0.1);
    }
    th, td {
      padding: 1rem;
      text-align: left;
      border-bottom: 1px solid #e1e5e9;
    }
    th {
      background: #667eea;
      color: white;
      font-weight: 600;
    }
    tr:last-child td {
      border-bottom: none;
    }
    tr:hover {
      background-color: #f8f9fa;
    }
    .status-pending {
      background: #fff3cd;
      color: #856404;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .status-approved {
      background: #d4edda;
      color: #155724;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .status-rejected {
      background: #f8d7da;
      color: #721c24;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .status-available {
      background: #d4edda;
      color: #155724;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .status-booked {
      background: #f8d7da;
      color: #721c24;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .approve-btn {
      background: #4CAF50;
      color: white;
      border: none;
      padding: 0.5rem 1rem;
      border-radius: 5px;
      margin-right: 0.5rem;
      cursor: pointer;
      font-weight: 500;
      transition: all 0.3s ease;
    }
    .reject-btn {
      background: #f44336;
      color: white;
      border: none;
      padding: 0.5rem 1rem;
      border-radius: 5px;
      cursor: pointer;
      font-weight: 500;
      transition: all 0.3s ease;
    }
    .edit-btn {
      background: #2196F3;
      color: white;
      border: none;
      padding: 0.5rem 1rem;
      border-radius: 5px;
      margin-right: 0.5rem;
      cursor: pointer;
      font-weight: 500;
      transition: all 0.3s ease;
    }
    .approve-btn:hover { background: #388e3c; transform: translateY(-2px); }
    .reject-btn:hover { background: #c62828; transform: translateY(-2px); }
    .edit-btn:hover { background: #1976D2; transform: translateY(-2px); }
    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0; top: 0; width: 100%; height: 100%;
      overflow: auto; background-color: rgba(0,0,0,0.5);
      justify-content: center; align-items: center;
    }
    .modal-content {
      background: white;
      padding: 2rem;
      border-radius: 15px;
      max-width: 600px;
      width: 100%;
      box-shadow: 0 4px 15px rgba(102, 126, 234, 0.2);
      max-height: 90vh;
      overflow-y: auto;
    }
    .modal-header {
      font-size: 1.5rem;
      margin-bottom: 1.5rem;
      color: #667eea;
      text-align: center;
    }
    .modal-close {
      float: right;
      cursor: pointer;
      font-weight: bold;
      color: #f44336;
      font-size: 1.5rem;
      margin-top: -1rem;
    }
    .modal-btn {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      color: white;
      padding: 0.75rem 1.5rem;
      border: none;
      border-radius: 8px;
      font-size: 1rem;
      font-weight: 600;
      cursor: pointer;
      width: 100%;
      margin-top: 1rem;
      transition: all 0.3s ease;
    }
    .modal-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
    }
    .no-data {
      text-align: center;
      padding: 3rem;
      color: #666;
      font-style: italic;
    }
    .role-admin {
      background: #e3f2fd;
      color: #1565c0;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .role-student {
      background: #f3e5f5;
      color: #7b1fa2;
      padding: 0.25rem 0.5rem;
      border-radius: 15px;
      font-size: 0.85rem;
      font-weight: 600;
    }
    @media (max-width: 900px) {
      .admin-container { padding: 1rem; }
      table, th, td { font-size: 0.95rem; }
      .form-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 600px) {
      .admin-container { padding: 0.5rem; }
      table, th, td { font-size: 0.85rem; }
      main { padding: 0.5rem; }
    }
    footer {
      background: rgba(0, 0, 0, 0.1);
      color: white;
      text-align: center;
      padding: 1rem;
      font-size: 0.9rem;
      backdrop-filter: blur(10px);
      margin-top: 2rem;
    }
  </style>
</head>
<body>
  <!-- Navigation -->
  <header>
    <a href="index1.html" class="logo-button">
      <i class="fas fa-building-columns"></i> Hostel Booking
    </a>
    <nav>
      <a href="index1.html"><i class="fas fa-home"></i> Home</a>
      <a href="rooms.html"><i class="fas fa-bed"></i> View Rooms</a>
      <a href="book.php"><i class="fas fa-calendar-check"></i> Book Hostel</a>
      <a href="login.php"><i class="fas fa-sign-in-alt"></i> Login</a>
      <button class="logout-btn" onclick="logout()">
        <i class="fas fa-sign-out-alt"></i> Logout
      </button>
    </nav>
  </header>
  <main>
    <div class="admin-container">
      <h2><i class="fas fa-user-shield"></i> Admin Panel: Complete Management System</h2>
      
      <?php if (!empty($message)): ?>
        <div class="message <?= $message_type ?>">
          <i class="fas fa-<?= $message_type === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
          <?= htmlspecialchars($message) ?>
        </div>
      <?php endif; ?>
      
      <!-- Tab Navigation -->
      <div class="section-tabs">
        <button class="tab-btn active" onclick="showTab('rooms')">
          <i class="fas fa-bed"></i> Manage Bookings
        </button>
        <button class="tab-btn" onclick="showTab('users')">
          <i class="fas fa-users"></i> Manage Users
        </button>
      </div>
      
      <!-- Rooms/Bookings Tab -->
      <div id="rooms" class="tab-content active">
        <!-- Available Hostel Rooms Section -->
        <div class="create-section">
          <h3><i class="fas fa-building"></i> Available Hostel Rooms</h3>
          <table>
            <thead>
              <tr>
                <th><i class="fas fa-bed"></i> Room Number</th>
                <th><i class="fas fa-home"></i> Type</th>
                <th><i class="fas fa-users"></i> Capacity</th>
                <th><i class="fas fa-info-circle"></i> Status</th>
                <th><i class="fas fa-cogs"></i> Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rooms_result && $rooms_result->num_rows > 0): ?>
                <?php while($room = $rooms_result->fetch_assoc()): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($room['room_number']) ?></strong></td>
                    <td><?= htmlspecialchars($room['type']) ?></td>
                    <td><?= htmlspecialchars($room['capacity']) ?> person(s)</td>
                    <td>
                      <span class="status-<?= strtolower($room['status']) ?>">
                        <?= htmlspecialchars($room['status']) ?>
                      </span>
                    </td>
                    <td>
                      <button onclick="openEditRoomModal('<?= $room['room_number'] ?>', '<?= $room['type'] ?>', '<?= $room['capacity'] ?>', '<?= $room['status'] ?>')" class="edit-btn">
                        <i class="fas fa-edit"></i> Edit
                      </button>
                      <form method="POST" style="display:inline;" onsubmit="return confirmDeleteRoom('<?= $room['room_number'] ?>');">
                        <input type="hidden" name="delete_room_number" value="<?= $room['room_number'] ?>">
                        <button type="submit" class="reject-btn">
                          <i class="fas fa-trash"></i> Delete
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="no-data">
                    <i class="fas fa-building" style="font-size: 3rem; color: #ccc; margin-bottom: 1rem;"></i>
                    <br>No rooms found.
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        
        <!-- Current Bookings Section -->
        <div class="create-section">
          <h3><i class="fas fa-calendar-check"></i> Current Bookings</h3>
          <table>
            <thead>
              <tr>
                <th><i class="fas fa-id-card"></i> Student ID</th>
                <th><i class="fas fa-user"></i> Full Name</th>
                <th><i class="fas fa-envelope"></i> Email</th>
                <th><i class="fas fa-venus-mars"></i> Gender</th>
                <th><i class="fas fa-graduation-cap"></i> Department</th>
                <th><i class="fas fa-calendar-alt"></i> Year</th>
                <th><i class="fas fa-bed"></i> Room Number</th>
                <th><i class="fas fa-info-circle"></i> Status</th>
                <th><i class="fas fa-cogs"></i> Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($bookings_result && $bookings_result->num_rows > 0): ?>
                <?php while($booking = $bookings_result->fetch_assoc()): ?>
                  <tr>
                    <td><?= htmlspecialchars($booking['student_id']) ?></td>
                    <td><?= htmlspecialchars($booking['full_name']) ?></td>
                    <td><?= htmlspecialchars($booking['email']) ?></td>
                    <td><?= htmlspecialchars($booking['gender']) ?></td>
                    <td><?= htmlspecialchars($booking['department']) ?></td>
                    <td><?= htmlspecialchars($booking['year']) ?></td>
                    <td><?= htmlspecialchars($booking['room_number']) ?></td>
                    <td>
                      <span class="status-<?= strtolower($booking['status']) ?>">
                        <?= htmlspecialchars($booking['status']) ?>
                      </span>
                    </td>
                    <td>
                      <button onclick="openEditBookingModal('<?= $booking['booking_id'] ?>', '<?= htmlspecialchars(addslashes($booking['student_id'])) ?>', '<?= htmlspecialchars(addslashes($booking['full_name'])) ?>', '<?= htmlspecialchars(addslashes($booking['email'])) ?>', '<?= $booking['gender'] ?>', '<?= htmlspecialchars(addslashes($booking['room_number'])) ?>', '<?= htmlspecialchars(addslashes($booking['department'])) ?>', '<?= $booking['year'] ?>', '<?= $booking['status'] ?>')" class="edit-btn">
                        <i class="fas fa-edit"></i> Edit
                      </button>
                      <form method="POST" style="display:inline;" onsubmit="return confirmDelete('<?= htmlspecialchars(addslashes($booking['full_name'])) ?>', '<?= $booking['room_number'] ?>');">
                        <input type="hidden" name="delete_booking_id" value="<?= $booking['booking_id'] ?>">
                        <button type="submit" class="reject-btn">
                          <i class="fas fa-trash"></i> Delete
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="9" class="no-data">
                    <i class="fas fa-calendar-check" style="font-size: 3rem; color: #ccc; margin-bottom: 1rem;"></i>
                    <br>No bookings found.
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        
        <!-- Create New Booking Section -->
        <div class="create-section">
          <h3><i class="fas fa-plus-circle"></i> Create New Booking</h3>
          <form method="POST">
            <div class="form-grid">
              <div class="form-group">
                <label for="new_student_id"><i class="fas fa-id-card"></i> Student ID:</label>
                <input type="text" name="new_student_id" required>
              </div>
              <div class="form-group">
                <label for="new_full_name"><i class="fas fa-user"></i> Full Name:</label>
                <input type="text" name="new_full_name" required>
              </div>
              <div class="form-group">
                <label for="new_email"><i class="fas fa-envelope"></i> Email:</label>
                <input type="email" name="new_email" required>
              </div>
              <div class="form-group">
                <label for="new_gender"><i class="fas fa-venus-mars"></i> Gender:</label>
                <select name="new_gender" required>
                  <option value="">Select Gender</option>
                  <option value="Male">Male</option>
                  <option value="Female">Female</option>
                </select>
              </div>
              <div class="form-group">
                <label for="new_department"><i class="fas fa-graduation-cap"></i> Department:</label>
                <input type="text" name="new_department" required>
              </div>
              <div class="form-group">
                <label for="new_year"><i class="fas fa-calendar-alt"></i> Year:</label>
                <input type="number" name="new_year" min="1" max="5" required>
              </div>
              <div class="form-group">
                <label for="new_room_number"><i class="fas fa-bed"></i> Room Number:</label>
                <select name="new_room_number" required>
                  <option value="">Select Room</option>
                  <?php if ($available_rooms_result && $available_rooms_result->num_rows > 0): ?>
                    <?php while($room = $available_rooms_result->fetch_assoc()): ?>
                      <option value="<?= $room['room_number'] ?>">
                        <?= $room['room_number'] ?> - <?= $room['type'] ?> (<?= $room['capacity'] ?> capacity)
                      </option>
                    <?php endwhile; ?>
                  <?php endif; ?>
                </select>
              </div>
            </div>
            <button type="submit" name="create_booking" class="create-btn">
              <i class="fas fa-plus"></i> Create Booking
            </button>
          </form>
        </div>
        
        <!-- Create Hostel Rooms Section -->
        <div class="create-section">
          <h3><i class="fas fa-plus-circle"></i> Create Hostel Rooms</h3>
          <form method="POST">
            <div class="form-grid">
              <div class="form-group">
                <label for="new_room_number"><i class="fas fa-bed"></i> Room Number:</label>
                <input type="text" name="new_room_number" required>
              </div>
              <div class="form-group">
                <label for="new_room_type"><i class="fas fa-home"></i> Type:</label>
                <select name="new_room_type" required>
                  <option value="">Select Type</option>
                  <option value="Single">Single</option>
                  <option value="Double">Double</option>
                </select>
              </div>
              <div class="form-group">
                <label for="new_room_capacity"><i class="fas fa-users"></i> Capacity:</label>
                <input type="number" name="new_room_capacity" min="1" max="4" required>
              </div>
              <div class="form-group">
                <label for="new_room_status"><i class="fas fa-info-circle"></i> Status:</label>
                <select name="new_room_status" required>
                  <option value="">Select Status</option>
                  <option value="Available">Available</option>
                  <option value="Booked">Booked</option>
                </select>
              </div>
            </div>
            <button type="submit" name="create_room" class="create-btn">
              <i class="fas fa-plus"></i> Create Room
            </button>
          </form>
        </div>
      </div>
      
      <!-- Users Tab -->
      <div id="users" class="tab-content">
        <!-- Create New User Section -->
        <div class="create-section">
          <h3><i class="fas fa-user-plus"></i> Create New User</h3>
          <form method="POST">
            <div class="form-grid">
              <div class="form-group">
                <label for="new_user_student_id"><i class="fas fa-id-card"></i> Student ID:</label>
                <input type="text" name="new_user_student_id" required>
              </div>
              <div class="form-group">
                <label for="new_user_full_name"><i class="fas fa-user"></i> Full Name:</label>
                <input type="text" name="new_user_full_name" required>
              </div>
              <div class="form-group">
                <label for="new_user_email"><i class="fas fa-envelope"></i> Email:</label>
                <input type="email" name="new_user_email" required>
              </div>
              <div class="form-group">
                <label for="new_user_password"><i class="fas fa-lock"></i> Password:</label>
                <input type="password" name="new_user_password" required>
              </div>
              <div class="form-group">
                <label for="new_user_gender"><i class="fas fa-venus-mars"></i> Gender:</label>
                <select name="new_user_gender" required>
                  <option value="">Select Gender</option>
                  <option value="Male">Male</option>
                  <option value="Female">Female</option>
                </select>
              </div>
              <div class="form-group">
                <label for="new_user_department"><i class="fas fa-graduation-cap"></i> Department:</label>
                <input type="text" name="new_user_department" required>
              </div>
              <div class="form-group">
                <label for="new_user_year"><i class="fas fa-calendar-alt"></i> Year:</label>
                <input type="number" name="new_user_year" min="1" max="5" required>
              </div>
              <div class="form-group">
                <label for="new_user_role"><i class="fas fa-user-tag"></i> Role:</label>
                <select name="new_user_role" required>
                  <option value="">Select Role</option>
                  <option value="student">Student</option>
                  <option value="admin">Admin</option>
                </select>
              </div>
            </div>
            <button type="submit" name="create_user" class="create-btn">
              <i class="fas fa-user-plus"></i> Create User
            </button>
          </form>
        </div>
        
        <!-- Users Table -->
        <div class="create-section">
          <h3><i class="fas fa-users"></i> All Users</h3>
          <table>
            <thead>
              <tr>
                <th><i class="fas fa-id-card"></i> Student ID</th>
                <th><i class="fas fa-user"></i> Full Name</th>
                <th><i class="fas fa-envelope"></i> Email</th>
                <th><i class="fas fa-graduation-cap"></i> Department</th>
                <th><i class="fas fa-venus-mars"></i> Gender</th>
                <th><i class="fas fa-calendar-alt"></i> Year</th>
                <th><i class="fas fa-user-tag"></i> Role</th>
                <th><i class="fas fa-cogs"></i> Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($users_result && $users_result->num_rows > 0): ?>
                <?php while($user = $users_result->fetch_assoc()): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($user['student_id']) ?></strong></td>
                    <td><?= htmlspecialchars($user['full_name']) ?></td>
                    <td><?= htmlspecialchars($user['email']) ?></td>
                    <td><?= htmlspecialchars($user['department']) ?></td>
                    <td><?= htmlspecialchars($user['gender']) ?></td>
                    <td><?= htmlspecialchars($user['year']) ?></td>
                    <td>
                      <span class="role-<?= strtolower($user['role']) ?>">
                        <?= htmlspecialchars($user['role']) ?>
                      </span>
                    </td>
                    <td>
                      <!-- Edit User Button -->
                      <button onclick="openEditUserModal('<?= $user['id'] ?>', '<?= htmlspecialchars(addslashes($user['student_id'])) ?>', '<?= htmlspecialchars(addslashes($user['full_name'])) ?>', '<?= htmlspecialchars(addslashes($user['email'])) ?>', '<?= $user['gender'] ?>', '<?= htmlspecialchars(addslashes($user['department'])) ?>', '<?= $user['year'] ?>', '<?= $user['role'] ?>')" class="edit-btn">
                        <i class="fas fa-edit"></i> Edit
                      </button>
                      
                      <?php if ($user['role'] !== 'admin'): ?>
                        <!-- Delete User Button -->
                        <form method="POST" style="display:inline;" onsubmit="return confirmDeleteUser('<?= htmlspecialchars(addslashes($user['full_name'])) ?>', '<?= $user['email'] ?>');">
                          <input type="hidden" name="delete_user_id" value="<?= $user['id'] ?>">
                          <button type="submit" class="reject-btn">
                            <i class="fas fa-trash"></i> Delete
                          </button>
                        </form>
                      <?php else: ?>
                        <span style="color: #666; font-style: italic;">Admin User</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8" class="no-data">
                    <i class="fas fa-users" style="font-size: 3rem; color: #ccc; margin-bottom: 1rem;"></i>
                    <br>No users found.
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      
      <!-- FIXED: Edit Booking Modal with all required fields -->
      <div id="editModal" class="modal">
        <div class="modal-content">
          <span class="modal-close" onclick="closeEditModal()">&times;</span>
          <h3 class="modal-header"><i class="fas fa-edit"></i> Edit Booking</h3>
          <form method="POST" id="editForm">
            <input type="hidden" name="edit_booking_id" id="edit_booking_id">
            
            <div class="form-group">
              <label for="edit_student_id"><i class="fas fa-id-card"></i> Student ID:</label>
              <input type="text" name="edit_student_id" id="edit_student_id" required>
            </div>
            
            <div class="form-group">
              <label for="edit_full_name"><i class="fas fa-user"></i> Full Name:</label>
              <input type="text" name="edit_full_name" id="edit_full_name" required>
            </div>
            
            <div class="form-group">
              <label for="edit_email"><i class="fas fa-envelope"></i> Email:</label>
              <input type="email" name="edit_email" id="edit_email" required>
            </div>
            
            <div class="form-group">
              <label for="edit_gender"><i class="fas fa-venus-mars"></i> Gender:</label>
              <select name="edit_gender" id="edit_gender" required>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
              </select>
            </div>
            
            <div class="form-group">
              <label for="edit_department"><i class="fas fa-graduation-cap"></i> Department:</label>
              <input type="text" name="edit_department" id="edit_department" required>
            </div>
            
            <div class="form-group">
              <label for="edit_year"><i class="fas fa-calendar-alt"></i> Year:</label>
              <input type="number" name="edit_year" id="edit_year" min="1" max="5" required>
            </div>
            
            <div class="form-group">
              <label for="edit_room_number"><i class="fas fa-bed"></i> Room Number:</label>
              <input type="text" name="edit_room_number" id="edit_room_number" required>
            </div>
            
            <div class="form-group">
              <label for="edit_status"><i class="fas fa-info-circle"></i> Status:</label>
              <select name="edit_status" id="edit_status" required>
                <option value="Pending">Pending</option>
                <option value="Approved">Approved</option>
                <option value="Rejected">Rejected</option>
              </select>
            </div>
            
            <button type="submit" class="modal-btn">
              <i class="fas fa-save"></i> Save Changes
            </button>
          </form>
        </div>
      </div>
      
      <!-- Edit User Modal -->
      <div id="editUserModal" class="modal">
        <div class="modal-content">
          <span class="modal-close" onclick="closeEditUserModal()">&times;</span>
          <h3 class="modal-header"><i class="fas fa-user-edit"></i> Edit User</h3>
          <form method="POST" id="editUserForm">
            <input type="hidden" name="edit_user_id" id="edit_user_id">
            
            <div class="form-group">
              <label for="edit_user_student_id"><i class="fas fa-id-card"></i> Student ID:</label>
              <input type="text" name="edit_user_student_id" id="edit_user_student_id" required>
            </div>
            
            <div class="form-group">
              <label for="edit_user_full_name"><i class="fas fa-user"></i> Full Name:</label>
              <input type="text" name="edit_user_full_name" id="edit_user_full_name" required>
            </div>
            
            <div class="form-group">
              <label for="edit_user_email"><i class="fas fa-envelope"></i> Email:</label>
              <input type="email" name="edit_user_email" id="edit_user_email" required>
            </div>
            
            <div class="form-group">
              <label for="edit_user_gender"><i class="fas fa-venus-mars"></i> Gender:</label>
              <select name="edit_user_gender" id="edit_user_gender" required>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
              </select>
            </div>
            
            <div class="form-group">
              <label for="edit_user_department"><i class="fas fa-graduation-cap"></i> Department:</label>
              <input type="text" name="edit_user_department" id="edit_user_user_department" required>
            </div>
            
            <div class="form-group">
              <label for="edit_user_year"><i class="fas fa-calendar-alt"></i> Year:</label>
              <input type="number" name="edit_user_year" id="edit_user_year" min="1" max="5" required>
            </div>
            
            <div class="form-group">
              <label for="edit_user_role"><i class="fas fa-user-tag"></i> Role:</label>
              <select name="edit_user_role" id="edit_user_role" required>
                <option value="student">Student</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            
            <button type="submit" class="modal-btn">
              <i class="fas fa-save"></i> Save Changes
            </button>
          </form>
        </div>
      </div>
      
      <!-- Edit Room Modal -->
      <div id="editRoomModal" class="modal">
        <div class="modal-content">
          <span class="modal-close" onclick="closeEditRoomModal()">&times;</span>
          <h3 class="modal-header"><i class="fas fa-edit"></i> Edit Room</h3>
          <form method="POST" id="editRoomForm">
            <input type="hidden" name="edit_room_number" id="edit_room_number">
            
            <div class="form-group">
              <label for="new_room_number"><i class="fas fa-bed"></i> Room Number:</label>
              <input type="text" name="new_room_number" id="new_room_number" required>
            </div>
            
            <div class="form-group">
              <label for="new_room_type"><i class="fas fa-home"></i> Type:</label>
              <select name="new_room_type" id="new_room_type" required>
                <option value="Single">Single</option>
                <option value="Double">Double</option>
              </select>
            </div>
            
            <div class="form-group">
              <label for="new_room_capacity"><i class="fas fa-users"></i> Capacity:</label>
              <input type="number" name="new_room_capacity" id="new_room_capacity" min="1" max="4" required>
            </div>
            
            <div class="form-group">
              <label for="new_room_status"><i class="fas fa-info-circle"></i> Status:</label>
              <select name="new_room_status" id="new_room_status" required>
                <option value="Available">Available</option>
                <option value="Booked">Booked</option>
              </select>
            </div>
            
            <button type="submit" class="modal-btn">
              <i class="fas fa-save"></i> Save Changes
            </button>
          </form>
        </div>
      </div>
    </div>
  </main>
  <footer>
    &copy; 2025 University Hostel Booking System. All rights reserved.
  </footer>
  
  <script>
    // Auto-hide success/error messages after 5 seconds
    setTimeout(function() {
      const messages = document.querySelectorAll('.message');
      messages.forEach(function(message) {
        message.style.opacity = '0';
        setTimeout(function() {
          message.style.display = 'none';
        }, 500);
      });
    }, 5000);
    
    function showTab(tabName) {
      // Hide all tab contents
      const tabContents = document.querySelectorAll('.tab-content');
      tabContents.forEach(function(content) {
        content.classList.remove('active');
      });
      
      // Remove active class from all tab buttons
      const tabButtons = document.querySelectorAll('.tab-btn');
      tabButtons.forEach(function(button) {
        button.classList.remove('active');
      });
      
      // Show selected tab content
      document.getElementById(tabName).classList.add('active');
      
      // Add active class to clicked button
      event.target.classList.add('active');
    }
    
    // FIXED: Updated booking edit modal function with all parameters
    function openEditBookingModal(id, studentId, fullName, email, gender, roomNumber, department, year, status) {
      console.log('Opening booking edit modal for:', id, studentId, fullName, email);
      document.getElementById('edit_booking_id').value = id;
      document.getElementById('edit_student_id').value = studentId;
      document.getElementById('edit_full_name').value = fullName;
      document.getElementById('edit_email').value = email;
      document.getElementById('edit_gender').value = gender;
      document.getElementById('edit_room_number').value = roomNumber;
      document.getElementById('edit_department').value = department;
      document.getElementById('edit_year').value = year;
      document.getElementById('edit_status').value = status;
      document.getElementById('editModal').style.display = 'flex';
    }
    
    function closeEditModal() {
      document.getElementById('editModal').style.display = 'none';
    }
    
    function openEditUserModal(id, studentId, fullName, email, gender, department, year, role) {
      console.log('Opening user edit modal for:', id, studentId, fullName, email);
      document.getElementById('edit_user_id').value = id;
      document.getElementById('edit_user_student_id').value = studentId;
      document.getElementById('edit_user_full_name').value = fullName;
      document.getElementById('edit_user_email').value = email;
      document.getElementById('edit_user_gender').value = gender;
      document.getElementById('edit_user_department').value = department;
      document.getElementById('edit_user_year').value = year;
      document.getElementById('edit_user_role').value = role;
      document.getElementById('editUserModal').style.display = 'flex';
    }
    
    function closeEditUserModal() {
      document.getElementById('editUserModal').style.display = 'none';
    }
    
    function openEditRoomModal(roomNumber, type, capacity, status) {
      console.log('Opening room edit modal for:', roomNumber, type, capacity, status);
      document.getElementById('edit_room_number').value = roomNumber;
      document.getElementById('new_room_number').value = roomNumber;
      document.getElementById('new_room_type').value = type;
      document.getElementById('new_room_capacity').value = capacity;
      document.getElementById('new_room_status').value = status;
      document.getElementById('editRoomModal').style.display = 'flex';
    }
    
    function closeEditRoomModal() {
      document.getElementById('editRoomModal').style.display = 'none';
    }
    
    function confirmDelete(fullName, roomNumber) {
      return confirm(`Are you sure you want to delete the booking for ${fullName} (Room ${roomNumber})?\n\nThis action cannot be undone.`);
    }
    
    function confirmDeleteUser(fullName, email) {
      return confirm(`Are you sure you want to delete user ${fullName} (${email})?\n\nThis will also delete all their bookings.\n\nThis action cannot be undone.`);
    }
    
    function confirmDeleteRoom(roomNumber) {
      return confirm(`Are you sure you want to delete room ${roomNumber}?\n\nThis action cannot be undone.`);
    }
    
    function logout() {
      if (confirm('Are you sure you want to logout?')) {
        window.location.href = 'login.php';
      }
    }
    
    // Close modal on clicking outside content
    window.onclick = function(event) {
      const editModal = document.getElementById('editModal');
      const editUserModal = document.getElementById('editUserModal');
      const editRoomModal = document.getElementById('editRoomModal');
      if (event.target === editModal) {
        closeEditModal();
      }
      if (event.target === editUserModal) {
        closeEditUserModal();
      }
      if (event.target === editRoomModal) {
        closeEditRoomModal();
      }
    }
    
    // Close modal on pressing Escape key
    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') {
        closeEditModal();
        closeEditUserModal();
        closeEditRoomModal();
      }
    });
  </script>
</body>
</html>