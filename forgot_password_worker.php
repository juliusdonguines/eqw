<?php
session_start();
include('db.php');

// Include PHPMailer (Manual - No Composer needed)
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$message = '';
$message_type = '';

// Check database connection
if (!$conn) {
    die("Database connection failed. Please contact the administrator.");
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = mysqli_real_escape_string($conn, trim($_POST['email']));
    
    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";
    } else {
        // Check if email exists in workers table and is approved
        $sql = "SELECT * FROM workers WHERE email = ? AND status = 'approved'";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $worker = $result->fetch_assoc();
                
                // Generate a unique token
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                
                // Store the token in database
                $insert_sql = "INSERT INTO password_resets (email, token, expires_at, created_at) 
                               VALUES (?, ?, ?, NOW()) 
                               ON DUPLICATE KEY UPDATE token = ?, expires_at = ?, created_at = NOW()";
                $insert_stmt = $conn->prepare($insert_sql);
                
                if ($insert_stmt) {
                    $insert_stmt->bind_param("sssss", $email, $token, $expires, $token, $expires);
                    
                    if ($insert_stmt->execute()) {
                        // Send email using PHPMailer
                        $reset_link = "http://" . $_SERVER['HTTP_HOST'] . "/reset_password_worker.php?token=" . $token;
                        
                        $mail = new PHPMailer(true);
                        
                        try {
                            // SMTP Configuration
                            $mail->isSMTP();
                            $mail->Host       = 'smtp.gmail.com'; // Gmail SMTP server
                            $mail->SMTPAuth   = true;
                            $mail->Username   = 'pesolosbaños@gmail.com'; // ⚠️ CHANGE THIS to your Gmail
                            $mail->Password   = 'adminlosbanos123456';     // ⚠️ CHANGE THIS to your Gmail App Password
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port       = 587;
                            
                            // Email settings
                            $mail->setFrom('your-email@gmail.com', 'PESO Los Baños'); // ⚠️ CHANGE THIS
                            $mail->addAddress($email, $worker['username']);
                            $mail->addReplyTo('noreply@pesolosbanos.com', 'PESO Los Baños');
                            
                            // Content
                            $mail->isHTML(true);
                            $mail->Subject = 'Password Reset Request - PESO Los Baños';
                            $mail->Body    = "
                            <html>
                            <head>
                                <title>Password Reset Request</title>
                                <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                            </head>
                            <body style='margin: 0; padding: 0; font-family: Arial, sans-serif;'>
                                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background-color: #ffffff;'>
                                    <div style='background-color: #77CDFF; color: white; padding: 20px; text-align: center;'>
                                        <h2 style='margin: 0; font-size: 24px;'>Password Reset Request</h2>
                                    </div>
                                    <div style='padding: 20px; background-color: #f9f9f9;'>
                                        <p style='font-size: 16px; line-height: 1.6;'>Hello " . htmlspecialchars($worker['username']) . ",</p>
                                        <p style='font-size: 16px; line-height: 1.6;'>We received a request to reset your password for your PESO Los Baños worker account.</p>
                                        <p style='font-size: 16px; line-height: 1.6;'>Click the button below to reset your password:</p>
                                        <div style='text-align: center; margin: 30px 0;'>
                                            <a href='" . $reset_link . "' style='display: inline-block; background-color: #77CDFF; color: white; padding: 12px 30px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px;'>Reset Password</a>
                                        </div>
                                        <p style='font-size: 14px; line-height: 1.6;'>Or copy and paste this link into your browser:</p>
                                        <p style='word-break: break-all; color: #77CDFF; font-size: 14px;'>" . $reset_link . "</p>
                                        <p style='font-size: 16px; line-height: 1.6;'><strong>This link will expire in 1 hour.</strong></p>
                                        <p style='font-size: 16px; line-height: 1.6;'>If you didn't request this password reset, please ignore this email.</p>
                                        <hr style='margin: 30px 0; border: none; border-top: 1px solid #ddd;'>
                                        <p style='color: #666; font-size: 12px; line-height: 1.6;'>This is an automated message from PESO Los Baños. Please do not reply to this email.</p>
                                    </div>
                                </div>
                            </body>
                            </html>
                            ";
                            
                            $mail->AltBody = "Hello " . $worker['username'] . ",\n\n" .
                                           "We received a request to reset your password.\n\n" .
                                           "Reset your password by visiting: " . $reset_link . "\n\n" .
                                           "This link will expire in 1 hour.\n\n" .
                                           "If you didn't request this, please ignore this email.";
                            
                            $mail->send();
                            $message = "Password reset instructions have been sent to your email address.";
                            $message_type = "success";
                            
                        } catch (Exception $e) {
                            $message = "Failed to send email. Please try again later or contact administrator.";
                            $message_type = "error";
                            // Log the error for debugging (remove in production)
                            error_log("Mail Error: {$mail->ErrorInfo}");
                        }
                    } else {
                        $message = "Something went wrong. Please try again later.";
                        $message_type = "error";
                    }
                    $insert_stmt->close();
                } else {
                    $message = "Database error. Please try again later.";
                    $message_type = "error";
                }
            } else {
                // Don't reveal whether email exists or not for security
                $message = "If the email address is registered and approved, you will receive password reset instructions.";
                $message_type = "info";
            }
            $stmt->close();
        } else {
            $message = "Database error. Please try again later.";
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
    <title>Forgot Password - PESO Los Baños</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-color: #77CDFF;
            --primary-dark: #5AB0E0;
            --accent-color: #F95454;
            --text-color: #333;
            --light-bg: #f7f7f7;
            --error-color: #e74c3c;
            --success-color: #2ecc71;
            --info-color: #3498db;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: white;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            color: var(--text-color);
            padding: 15px;
        }

        .forgot-password-card {
            width: 100%;
            max-width: 450px;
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
            padding: 30px 20px;
            text-align: center;
            position: relative;
        }

        .card-header h2 {
            font-size: clamp(22px, 5vw, 28px);
            margin: 0 0 10px 0;
            font-weight: 600;
        }

        .card-header p {
            margin: 0;
            opacity: 0.9;
            font-size: clamp(14px, 3.5vw, 16px);
            line-height: 1.5;
            padding: 0 10px;
        }

        .back-to-login {
            position: absolute;
            top: 15px;
            left: 15px;
            color: white;
            text-decoration: none;
            font-size: clamp(13px, 3vw, 14px);
            display: flex;
            align-items: center;
            opacity: 0.9;
            transition: opacity 0.3s;
            padding: 5px;
        }

        .back-to-login:hover {
            opacity: 1;
        }

        .back-arrow {
            margin-right: 5px;
            font-size: clamp(14px, 3.5vw, 16px);
        }

        .card-body {
            padding: clamp(25px, 6vw, 40px) clamp(20px, 5vw, 30px);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #555;
            font-size: clamp(14px, 3.5vw, 15px);
        }

        .form-control {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: clamp(14px, 3.5vw, 16px);
            transition: all 0.3s ease;
            background-color: #fafafa;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(119, 205, 255, 0.1);
            outline: none;
            background-color: white;
        }

        .submit-btn {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 14px;
            width: 100%;
            font-size: clamp(14px, 3.5vw, 16px);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }

        .submit-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(119, 205, 255, 0.3);
        }

        .submit-btn:active:not(:disabled) {
            transform: translateY(0);
        }

        .submit-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .alert {
            padding: 15px 18px;
            border-radius: 8px;
            font-size: clamp(13px, 3vw, 14px);
            margin-bottom: 20px;
            border: 1px solid transparent;
            line-height: 1.5;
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

        .alert-info {
            background-color: #eff6ff;
            color: var(--info-color);
            border-color: #93c5fd;
        }

        .success-actions {
            text-align: center;
            margin-top: 20px;
        }

        .back-to-login-btn {
            display: inline-block;
            background-color: var(--primary-color);
            color: white;
            padding: 12px 30px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            font-size: clamp(14px, 3.5vw, 15px);
            transition: all 0.3s ease;
        }

        .back-to-login-btn:hover {
            background-color: var(--primary-dark);
            transform: translateY(-1px);
        }

        .back-to-login-btn:active {
            transform: translateY(0);
        }

        .help-text {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            text-align: center;
            font-size: clamp(13px, 3vw, 14px);
            line-height: 1.8;
        }

        .help-text p {
            margin: 8px 0;
            color: #666;
        }

        .help-text a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
        }

        .help-text a:hover {
            color: var(--accent-color);
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }

            .forgot-password-card {
                max-width: 100%;
            }

            .card-header {
                padding: 25px 15px;
            }

            .card-body {
                padding: 30px 20px;
            }

            .back-to-login {
                top: 12px;
                left: 12px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 0;
                align-items: flex-start;
            }

            .forgot-password-card {
                border-radius: 0;
                min-height: 100vh;
                box-shadow: none;
                display: flex;
                flex-direction: column;
            }

            .card-header {
                padding: 60px 20px 25px;
                border-radius: 0;
            }

            .card-body {
                padding: 25px 20px;
                flex: 1;
            }

            .back-to-login {
                top: 10px;
                left: 10px;
            }

            .form-control {
                padding: 12px 14px;
            }

            .submit-btn {
                padding: 13px;
            }

            .help-text {
                margin-top: 20px;
                padding-top: 15px;
            }
        }

        @media (max-width: 360px) {
            .card-header {
                padding: 50px 15px 20px;
            }

            .card-body {
                padding: 20px 15px;
            }

            .form-control {
                padding: 11px 12px;
            }

            .submit-btn {
                padding: 12px;
            }
        }

        @media (hover: none) and (pointer: coarse) {
            .back-to-login,
            .submit-btn,
            .back-to-login-btn,
            .help-text a {
                min-height: 44px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }

            .form-control {
                font-size: 16px;
            }
        }

        @media (max-width: 768px) and (orientation: landscape) {
            body {
                align-items: flex-start;
                padding: 10px;
            }

            .forgot-password-card {
                margin: 10px auto;
                min-height: auto;
            }

            .card-header {
                padding: 20px 15px;
            }

            .card-body {
                padding: 20px;
            }
        }

        @media (-webkit-min-device-pixel-ratio: 2), (min-resolution: 192dpi) {
            .forgot-password-card {
                box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
            }
        }
    </style>
</head>
<body>
    <div class="forgot-password-card">
        <div class="card-header">
            <a href="login_worker.php" class="back-to-login">
                <span class="back-arrow">←</span> Back to Login
            </a>
            <h2>Reset Password</h2>
            <p>Enter your email address and we'll send you instructions to reset your password.</p>
        </div>
        
        <div class="card-body">
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($message_type !== 'success'): ?>
            <form action="forgot_password_worker.php" method="POST" id="forgotPasswordForm">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" class="form-control" name="email" id="email" 
                           placeholder="Enter your registered email address" 
                           value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                           required>
                </div>
                
                <button type="submit" class="submit-btn" id="submitBtn">
                    <span class="btn-text">Send Reset Instructions</span>
                    <span class="btn-loader" style="display: none;">Sending...</span>
                </button>
            </form>
            <?php else: ?>
            <div class="success-actions">
                <a href="login_worker.php" class="back-to-login-btn">Back to Login</a>
            </div>
            <?php endif; ?>
            
            <div class="help-text">
                <p>Remember your password? <a href="login_worker.php">Sign in here</a></p>
                <p>Need help? Contact the administrator</p>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('forgotPasswordForm')?.addEventListener('submit', function() {
            const submitBtn = document.getElementById('submitBtn');
            const btnText = submitBtn.querySelector('.btn-text');
            const btnLoader = submitBtn.querySelector('.btn-loader');
            
            submitBtn.disabled = true;
            btnText.style.display = 'none';
            btnLoader.style.display = 'inline';
        });

        let isSubmitting = false;
        document.getElementById('forgotPasswordForm')?.addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            isSubmitting = true;
        });
    </script>
</body>
</html>