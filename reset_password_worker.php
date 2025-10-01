<?php
session_start();
include('db.php');

$token = isset($_GET['token']) ? $_GET['token'] : '';
$message = '';
$message_type = '';
$valid_token = false;

// Check if token is provided and valid
if (!empty($token)) {
    $sql = "SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW()";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $valid_token = true;
        $reset_data = $result->fetch_assoc();
    } else {
        $message = "Invalid or expired reset token. Please request a new password reset.";
        $message_type = "error";
    }
} else {
    $message = "No reset token provided.";
    $message_type = "error";
}

// Handle password reset form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && $valid_token) {
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validate passwords
    if (strlen($new_password) < 8) {
        $message = "Password must be at least 8 characters long.";
        $message_type = "error";
    } elseif ($new_password !== $confirm_password) {
        $message = "Passwords do not match.";
        $message_type = "error";
    } else {
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update the worker's password
        $update_sql = "UPDATE workers SET password = ? WHERE email = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ss", $hashed_password, $reset_data['email']);
        
        if ($update_stmt->execute()) {
            // Delete the used token
            $delete_sql = "DELETE FROM password_resets WHERE token = ?";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param("s", $token);
            $delete_stmt->execute();
            
            $message = "Password has been successfully reset. You can now login with your new password.";
            $message_type = "success";
            $valid_token = false; // Prevent form from showing again
        } else {
            $message = "Failed to update password. Please try again.";
            $message_type = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - PESO Los Baños</title>
</head>
<body>
    <div class="reset-password-card">
        <div class="card-header">
            <a href="login_worker.php" class="back-to-login">
                <span class="back-arrow">←</span> Back to Login
            </a>
            <h2><?php echo $valid_token ? 'Set New Password' : 'Password Reset'; ?></h2>
            <?php if ($valid_token): ?>
                <p>Enter your new password below.</p>
            <?php endif; ?>
        </div>
        
        <div class="card-body">
            <!-- Display Messages -->
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($valid_token): ?>
            <form action="reset_password_worker.php?token=<?php echo htmlspecialchars($token); ?>" method="POST" id="resetPasswordForm">
                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <input type="password" class="form-control" name="new_password" id="new_password" 
                           placeholder="Enter new password (min. 8 characters)" required minlength="8">
                    <div class="password-strength" id="passwordStrength"></div>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" class="form-control" name="confirm_password" id="confirm_password" 
                           placeholder="Confirm your new password" required>
                    <div class="password-match" id="passwordMatch"></div>
                </div>
                
                <div class="password-requirements">
                    <h4>Password Requirements:</h4>
                    <ul>
                        <li id="length">At least 8 characters</li>
                        <li id="uppercase">At least one uppercase letter</li>
                        <li id="lowercase">At least one lowercase letter</li>
                        <li id="number">At least one number</li>
                    </ul>
                </div>
                
                <button type="submit" class="submit-btn" id="submitBtn">
                    Reset Password
                </button>
            </form>
            <?php elseif ($message_type === 'success'): ?>
            <div class="success-actions">
                <a href="login_worker.php" class="login-btn">Go to Login</a>
            </div>
            <?php else: ?>
            <div class="error-actions">
                <a href="forgot_password_worker.php" class="retry-btn">Request New Reset Link</a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_password');
            const submitBtn = document.getElementById('submitBtn');
            
            if (newPassword && confirmPassword) {
                // Password strength checker
                newPassword.addEventListener('input', function() {
                    checkPasswordStrength(this.value);
                    checkPasswordMatch();
                });
                
                // Password match checker
                confirmPassword.addEventListener('input', checkPasswordMatch);
                
                function checkPasswordStrength(password) {
                    const requirements = {
                        length: password.length >= 8,
                        uppercase: /[A-Z]/.test(password),
                        lowercase: /[a-z]/.test(password),
                        number: /\d/.test(password)
                    };
                    
                    // Update requirement indicators
                    for (const [req, met] of Object.entries(requirements)) {
                        const element = document.getElementById(req);
                        if (element) {
                            element.className = met ? 'requirement-met' : 'requirement-unmet';
                        }
                    }
                    
                    // Update strength indicator
                    const strength = Object.values(requirements).filter(Boolean).length;
                    const strengthElement = document.getElementById('passwordStrength');
                    if (strengthElement) {
                        if (strength === 0) {
                            strengthElement.textContent = '';
                        } else if (strength <= 2) {
                            strengthElement.textContent = 'Weak';
                            strengthElement.className = 'strength-weak';
                        } else if (strength === 3) {
                            strengthElement.textContent = 'Good';
                            strengthElement.className = 'strength-good';
                        } else {
                            strengthElement.textContent = 'Strong';
                            strengthElement.className = 'strength-strong';
                        }
                    }
                }
                
                function checkPasswordMatch() {
                    const password = newPassword.value;
                    const confirm = confirmPassword.value;
                    const matchElement = document.getElementById('passwordMatch');
                    
                    if (confirm === '') {
                        matchElement.textContent = '';
                        matchElement.className = '';
                    } else if (password === confirm) {
                        matchElement.textContent = 'Passwords match ✓';
                        matchElement.className = 'match-success';
                    } else {
                        matchElement.textContent = 'Passwords do not match ✗';
                        matchElement.className = 'match-error';
                    }
                    
                    // Enable/disable submit button
                    const allRequirementsMet = password.length >= 8 && 
                                               /[A-Z]/.test(password) && 
                                               /[a-z]/.test(password) && 
                                               /\d/.test(password) && 
                                               password === confirm;
                    
                    if (submitBtn) {
                        submitBtn.disabled = !allRequirementsMet;
                    }
                }
            }
        });
    </script>
</body>
</html>

<style>
:root {
    --primary-color: #77CDFF;
    --primary-dark: #5AB0E0;
    --accent-color: #F95454;
    --text-color: #333;
    --light-bg: #f7f7f7;
    --error-color: #e74c3c;
    --success-color: #2ecc71;
    --warning-color: #f39c12;
}

body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    margin: 0;
    color: var(--text-color);
    padding: 20px;
}

.reset-password-card {
    width: 100%;
    max-width: 500px;
    background-color: white;
    border-radius: 12px;
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
    overflow: hidden;
    animation: slideUp 0.5s ease-out;
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.card-header {
    background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
    color: white;
    padding: 30px;
    text-align: center;
    position: relative;
}

.card-header h2 {
    font-size: 28px;
    margin: 0 0 10px 0;
    font-weight: 600;
}

.card-header p {
    margin: 0;
    opacity: 0.9;
    font-size: 16px;
    line-height: 1.4;
}

.back-to-login {
    position: absolute;
    top: 20px;
    left: 20px;
    color: white;
    text-decoration: none;
    font-size: 14px;
    display: flex;
    align-items: center;
    opacity: 0.9;
    transition: opacity 0.3s;
}

.back-to-login:hover {
    opacity: 1;
    text-decoration: underline;
}

.back-arrow {
    margin-right: 5px;
    font-size: 16px;
}

.card-body {
    padding: 40px 30px;
}

.form-group {
    margin-bottom: 25px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #555;
    font-size: 15px;
}

.form-control {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 16px;
    transition: all 0.3s ease;
    background-color: #fafafa;
}

.form-control:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px rgba(119, 205, 255, 0.1);
    outline: none;
    background-color: white;
}

.password-strength, .password-match {
    font-size: 12px;
    margin-top: 5px;
    font-weight: 500;
}

.strength-weak { color: var(--error-color); }
.strength-good { color: var(--warning-color); }
.strength-strong { color: var(--success-color); }

.match-success { color: var(--success-color); }
.match-error { color: var(--error-color); }

.password-requirements {
    background-color: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 20px;
    margin: 25px 0;
}

.password-requirements h4 {
    margin: 0 0 15px 0;
    font-size: 16px;
    color: var(--text-color);
}

.password-requirements ul {
    margin: 0;
    padding-left: 20px;
    list-style: none;
}

.password-requirements li {
    margin: 8px 0;
    font-size: 14px;
    transition: color 0.3s ease;
}

.password-requirements li:before {
    content: "○ ";
    margin-right: 8px;
    transition: all 0.3s ease;
}

.requirement-met {
    color: var(--success-color) !important;
}

.requirement-met:before {
    content: "✓ ";
    color: var(--success-color);
}

.requirement-unmet {
    color: #666;
}

.submit-btn {
    background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
    color: white;
    border: none;
    border-radius: 8px;
    padding: 14px;
    width: 100%;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
}

.submit-btn:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(119, 205, 255, 0.3);
}

.submit-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    transform: none;
    background: #ccc;
}

.alert {
    padding: 15px 18px;
    border-radius: 8px;
    font-size: 14px;
    margin-bottom: 25px;
    border: 1px solid transparent;
}

.alert-error {
    background-color: #fdf2f2;
    color: var(--error-color);
    border-color: #fca5a5;
}

.alert-success {
    background-color: #f0fdf4;
    color: var(--success-color);
    border-color: #86efac;
}

.success-actions, .error-actions {
    text-align: center;
    margin-top: 20px;
}

.login-btn, .retry-btn {
    display: inline-block;
    padding: 12px 30px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
    transition: all 0.3s ease;
}

.login-btn {
    background-color: var(--success-color);
    color: white;
}

.login-btn:hover {
    background-color: #27ae60;
    transform: translateY(-1px);
}

.retry-btn {
    background-color: var(--primary-color);
    color: white;
}

.retry-btn:hover {
    background-color: var(--primary-dark);
    transform: translateY(-1px);
}

@media (max-width: 480px) {
    .reset-password-card {
        margin: 0;
        border-radius: 0;
        min-height: 100vh;
    }
    
    .card-header {
        padding: 25px 20px;
    }
    
    .card-body {
        padding: 30px 20px;
    }
}
</style>