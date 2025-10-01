<?php 
session_start(); 
include('db.php');

// Check if admin is logged in
if (!isset($_SESSION['admin_username'])) {
    echo "<script>alert('Unauthorized access! Please log in as admin.'); window.location='login_admin.php';</script>";
    exit();
}

// Ensure admin_id is set
if (!isset($_SESSION['admin_id'])) {
    $username = $_SESSION['admin_username'] ?? null;

    if ($username) {
        $sql = "SELECT id FROM admins WHERE username = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $_SESSION['admin_id'] = $row['id']; // ✅ Now admin_id is set
        } else {
            echo "<script>alert('Admin not found! Please log in again.'); window.location='login_admin.php';</script>";
            exit();
        }
    } else {
        echo "<script>alert('Session expired! Please log in again.'); window.location='login_admin.php';</script>";
        exit();
    }
}

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $admin_id = $_SESSION['admin_id'];
    
    // Delete only if it belongs to this admin
    $sql = "DELETE FROM recommendations WHERE id = ? AND admin_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $delete_id, $admin_id);
    
    if ($stmt->execute()) {
        echo "<script>alert('Recommendation deleted successfully!'); window.location='admin_recommendations.php';</script>";
    } else {
        echo "<script>alert('Error deleting recommendation!'); window.location='admin_recommendations.php';</script>";
    }
    exit();
}

// Process the form submission for posting recommendations
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $location = trim($_POST['location']);
    $time = trim($_POST['time']);
    $admin_id = $_SESSION['admin_id']; // ✅ Now it will not be NULL

    // Ensure the recommendations table exists
    $sql_check = "CREATE TABLE IF NOT EXISTS recommendations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        location VARCHAR(255) NOT NULL,
        time TIME,
        admin_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
    )";
    $conn->query($sql_check);

    // Insert recommendation into the database
    $sql = "INSERT INTO recommendations (title, description, location, time, admin_id, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssi", $title, $description, $location, $time, $admin_id);

    if ($stmt->execute()) {
        echo "<script>alert('Recommendation posted successfully!'); window.location='admin_recommendations.php';</script>";
        exit();
    } else {
        echo "<script>alert('Error posting recommendation: " . $stmt->error . "'); window.location='admin_recommendations.php';</script>";
        exit();
    }
}

// Fetch recommendations posted by this admin
$admin_id = $_SESSION['admin_id'];
$sql = "SELECT * FROM recommendations WHERE admin_id = ? ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$recommendations = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Post Recommendation</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #5271ff;
            --secondary: #ff6b6b;
            --dark: #2c3e50;
            --light: #f8f9fa;
            --success: #2ecc71;
            --border: #e9ecef;
            --shadow: rgba(0, 0, 0, 0.05);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        
        body {
            background-color: #f5f7fa;
            color: var(--dark);
            line-height: 1.6;
            padding: 20px;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 8px 20px var(--shadow);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .header {
            background: var(--primary);
            color: white;
            padding: 20px 30px;
            position: relative;
        }
        
        .header h2 {
            font-size: 24px;
            font-weight: 600;
        }
        
        .header p {
            opacity: 0.8;
            margin-top: 5px;
        }
        
        .form-container {
            padding: 30px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(82, 113, 255, 0.1);
            outline: none;
        }
        
        textarea.form-control {
            min-height: 150px;
            resize: vertical;
        }
        
        .btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s, transform 0.2s;
        }
        
        .btn:hover {
            background: #4262e8;
            transform: translateY(-2px);
        }
        
        .btn-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .back-link {
            color: #6c757d;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .back-link i {
            margin-right: 5px;
        }
        
        .back-link:hover {
            color: var(--dark);
        }

        /* Posted Recommendations Section */
        .recommendations-section {
            max-width: 800px;
            margin: 0 auto;
        }

        .recommendations-header {
            background: var(--primary);
            color: white;
            padding: 20px 30px;
            border-radius: 12px 12px 0 0;
        }

        .recommendations-header h2 {
            font-size: 24px;
            font-weight: 600;
            display: flex;
            align-items: center;
        }

        .recommendations-header h2 i {
            margin-right: 10px;
        }

        .recommendations-list {
            background: white;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 8px 20px var(--shadow);
            padding: 20px;
        }

        .recommendation-card {
            background: var(--light);
            border-left: 4px solid var(--primary);
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .recommendation-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 12px var(--shadow);
        }

        .recommendation-card:last-child {
            margin-bottom: 0;
        }

        .recommendation-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .recommendation-description {
            color: #6c757d;
            margin-bottom: 15px;
            line-height: 1.6;
        }

        .recommendation-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            font-size: 14px;
            color: #6c757d;
        }

        .meta-item {
            display: flex;
            align-items: center;
        }

        .meta-item i {
            color: var(--primary);
            margin-right: 6px;
        }

        .delete-btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.3s;
        }

        .delete-btn:hover {
            background: #e55555;
        }

        .no-recommendations {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }

        .no-recommendations i {
            font-size: 48px;
            color: var(--border);
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h2>Post a Job or Training Recommendation</h2>
        <p>Share opportunities that might benefit your clients and workers</p>
    </div>
    
    <div class="form-container">
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <div class="form-group">
                <label for="title">Title</label>
                <input type="text" id="title" name="title" class="form-control" placeholder="Enter a descriptive title" required>
            </div>

            <div class="form-group">
                <label for="description">Description and Specific date</label>
                <textarea id="description" name="description" class="form-control" placeholder="Provide details about this opportunity..." required></textarea>
            </div>

            <div class="form-group">
                <label for="location">Location</label>
                <input type="text" id="location" name="location" class="form-control" placeholder="City, region, or remote" required>
            </div>

            <div class="form-group">
                <label for="time">Time</label>
                <input type="time" id="time" name="time" class="form-control" required>
            </div>

            <div class="btn-container">
                <a href="admin_dashboard.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
                <button type="submit" class="btn">Post Recommendation</button>
            </div>
        </form>
    </div>
</div>

<!-- Posted Recommendations Section -->
<div class="recommendations-section">
    <div class="recommendations-header">
        <h2><i class="fas fa-list-check"></i> Posted Recommendations</h2>
    </div>
    
    <div class="recommendations-list">
        <?php if ($recommendations->num_rows > 0): ?>
            <?php while ($rec = $recommendations->fetch_assoc()): ?>
                <div class="recommendation-card">
                    <div class="recommendation-title">
                        <span><?php echo htmlspecialchars($rec['title']); ?></span>
                        <button class="delete-btn" onclick="if(confirm('Are you sure you want to delete this recommendation?')) { window.location.href='admin_recommendations.php?delete_id=<?php echo $rec['id']; ?>'; }">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
                    <div class="recommendation-description">
                        <?php echo nl2br(htmlspecialchars($rec['description'])); ?>
                    </div>
                    <div class="recommendation-meta">
                        <div class="meta-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($rec['location']); ?></span>
                        </div>
                        <?php if (!empty($rec['time'])): ?>
                        <div class="meta-item">
                            <i class="fas fa-clock"></i>
                            <span><?php echo date('g:i A', strtotime($rec['time'])); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="meta-item">
                            <i class="fas fa-calendar"></i>
                            <span><?php echo date('M d, Y', strtotime($rec['created_at'])); ?></span>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="no-recommendations">
                <i class="fas fa-inbox"></i>
                <p>No recommendations posted yet. Create your first one above!</p>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>