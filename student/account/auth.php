<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/services/mailer.php';

// Coming from "APPLY NOW" while logged out: remember the scholarship so the student can continue after logging in.
if (isset($_GET['apply']) && (int)$_GET['apply'] > 0) {
    $_SESSION['after_login'] = url('student/apply.php?id=' . (int)$_GET['apply']);
}
if (student_logged_in()) {
    redirect('student/applications/home.php');
}

$tab    = ($_POST['form'] ?? $_GET['tab'] ?? 'login') === 'signup' ? 'signup' : 'login';
$errors = [];
$old    = ['full_name' => '', 'email' => '', 'birthday' => '', 'program' => '', 'year_section' => '', 'has_existing_scholarship' => '0', 'existing_provider_name' => '', 'existing_scholarship_title' => '', 'existing_scholarship_start_year' => '', 'existing_scholarship_end_year' => ''];
$loginError = '';

/* ---------------------------------------------------------------------
 * Helpers for the Sign Up OTP step
 * ------------------------------------------------------------------- */
function otp_find_pending(): ?array
{
    $id = $_SESSION['signup_otp_id'] ?? null;
    if (!$id) { return null; }
    $st = db()->prepare('SELECT * FROM signup_otps WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        unset($_SESSION['signup_otp_id']);
        return null;
    }
    if ($row['expires_at'] < date('Y-m-d H:i:s')) {
        db()->prepare('DELETE FROM signup_otps WHERE id = ?')->execute([$row['id']]);
        unset($_SESSION['signup_otp_id']);
        return null;
    }
    return $row;
}

function otp_clear_pending(): void
{
    $id = $_SESSION['signup_otp_id'] ?? null;
    if ($id) {
        db()->prepare('DELETE FROM signup_otps WHERE id = ?')->execute([$id]);
    }
    unset($_SESSION['signup_otp_id']);
}

$otpErrors = [];
$otpInfo   = '';
$pending   = otp_find_pending();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $formName = (string)($_POST['form'] ?? '');

    /* ---------------- Sign up (step 1: collect info, send OTP) ---------------- */
    if ($formName === 'signup') {
        foreach (['full_name', 'birthday', 'program', 'year_section'] as $k) {
            $old[$k] = trim((string)($_POST[$k] ?? ''));
        }
        $old['email'] = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $old['has_existing_scholarship'] = (($_POST['has_existing_scholarship'] ?? '0') === '1') ? '1' : '0';
        foreach (['existing_provider_name','existing_scholarship_title','existing_scholarship_start_year','existing_scholarship_end_year'] as $k) { $old[$k] = trim((string)($_POST[$k] ?? '')); }
        if ($old['has_existing_scholarship'] === '1') {
            if ($old['existing_provider_name'] === '' || $old['existing_scholarship_title'] === '' || !ctype_digit($old['existing_scholarship_start_year']) || !ctype_digit($old['existing_scholarship_end_year']) || (int)$old['existing_scholarship_start_year'] > (int)$old['existing_scholarship_end_year']) {
                $errors[] = 'Please provide the existing scholarship provider, title, and valid start/end years.';
            }
        }
        $pwd  = (string)($_POST['password'] ?? '');
        $pwd2 = (string)($_POST['password2'] ?? '');
        if (($_POST['privacy_ack'] ?? '') !== '1') {
            $errors[] = 'Please read the full Data Privacy Notice and confirm your agreement before creating an account.';
        }

        if ($old['full_name'] === '' || $old['email'] === '' || $old['birthday'] === ''
            || $old['program'] === '' || $old['year_section'] === '') {
            $errors[] = 'Please fill in all fields.';
        }
        if (mb_strlen($old['full_name']) > 150 || mb_strlen($old['program']) > 100 || mb_strlen($old['year_section']) > 30) {
            $errors[] = 'One of the fields is too long.';
        }
        if ($old['email'] !== '' && (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 190)) {
            $errors[] = 'Please enter a valid email address.';
        }
        $bd = DateTime::createFromFormat('Y-m-d', $old['birthday']);
        if ($old['birthday'] !== '' && (!$bd || $bd->format('Y-m-d') !== $old['birthday'] || $old['birthday'] >= date('Y-m-d'))) {
            $errors[] = 'Please enter a valid birthday.';
        }
        array_push($errors, ...password_errors($pwd));
        if ($pwd !== $pwd2) {
            $errors[] = 'Passwords do not match.';
        }
        if (!$errors) {
            $chkEmail = db()->prepare('SELECT COUNT(*) FROM students WHERE LOWER(email) = ?');
            $chkEmail->execute([$old['email']]);
            if ((int)$chkEmail->fetchColumn() > 0) {
                $errors[] = 'That email address is already registered. Please log in instead.';
            }
        }
        if (!$errors) {
            db()->exec('DELETE FROM signup_otps WHERE expires_at < NOW()');
            $recent = db()->prepare(
                "SELECT EXTRACT(EPOCH FROM (NOW() - last_sent_at)) AS elapsed
                 FROM signup_otps WHERE LOWER(email) = ? ORDER BY last_sent_at DESC LIMIT 1"
            );
            $recent->execute([$old['email']]);
            $elapsed = $recent->fetchColumn();
            if ($elapsed !== false && (float)$elapsed < OTP_RESEND_COOLDOWN_SECONDS) {
                $wait = (int)ceil(OTP_RESEND_COOLDOWN_SECONDS - (float)$elapsed);
                $errors[] = "A verification code was recently sent to this email. Please wait {$wait} second(s) before requesting another.";
            }
        }
        if (!$errors) {
            $payload = json_encode([
                'full_name'     => $old['full_name'],
                'email'         => $old['email'],
                'birthday'      => $old['birthday'],
                'program'       => $old['program'],
                'year_section'  => $old['year_section'],
                'has_existing_scholarship' => (int)$old['has_existing_scholarship'],
                'existing_provider_name' => $old['existing_provider_name'],
                'existing_scholarship_title' => $old['existing_scholarship_title'],
                'existing_scholarship_start_year' => $old['existing_scholarship_start_year'] !== '' ? (int)$old['existing_scholarship_start_year'] : null,
                'existing_scholarship_end_year' => $old['existing_scholarship_end_year'] !== '' ? (int)$old['existing_scholarship_end_year'] : null,
                'password_hash' => password_hash($pwd, PASSWORD_DEFAULT),
                'privacy_accepted_at' => date('Y-m-d H:i:s'),
                'privacy_policy_version' => '1.0',
            ], JSON_UNESCAPED_UNICODE);

            $otp = generate_otp();
            otp_clear_pending(); // remove any earlier unfinished attempt tied to this browser session

            $otpStmt = db()->prepare(
                'INSERT INTO signup_otps (email, otp_hash, payload, expires_at, last_sent_at) VALUES (?,?,?,?,NOW()) RETURNING id'
            );
            $otpStmt->execute([
                $old['email'],
                password_hash($otp, PASSWORD_DEFAULT),
                $payload,
                date('Y-m-d H:i:s', time() + OTP_TTL_MINUTES * 60),
            ]);
            $_SESSION['signup_otp_id'] = (int)$otpStmt->fetchColumn();

            [$sent, $mailErr] = send_otp_email($old['email'], $old['full_name'], $otp);
            if (!$sent) {
                error_log('VeriScholar OTP mail failed: ' . $mailErr);
                $errors[] = 'We could not send the verification email right now. Please check the email address and try again.';
                otp_clear_pending();
            } else {
                flash('success', 'We sent a 6-digit verification code to ' . $old['email'] . '. Please check your inbox (and Spam folder).');
                redirect('student/account/auth.php?tab=signup');
            }
        }
        $tab = 'signup';

    /* ---------------- Sign up (step 2: verify the OTP) ---------------- */
    } elseif ($formName === 'verify_otp') {
        $tab  = 'signup';
        $code = trim((string)($_POST['otp'] ?? ''));
        $row  = otp_find_pending();

        if (!$row) {
            $otpErrors[] = 'Your verification code expired or was not found. Please sign up again.';
        } elseif ((int)$row['attempts'] >= OTP_MAX_ATTEMPTS) {
            otp_clear_pending();
            $otpErrors[] = 'Too many incorrect attempts. Please sign up again to receive a new code.';
        } elseif ($code === '' || !password_verify($code, $row['otp_hash'])) {
            $nextAttempts = (int)$row['attempts'] + 1;
            if ($nextAttempts >= OTP_MAX_ATTEMPTS) {
                otp_clear_pending();
                $otpErrors[] = 'Too many incorrect attempts. Please sign up again to receive a new code.';
                $pending = null;
            } else {
                db()->prepare('UPDATE signup_otps SET attempts = ? WHERE id = ?')->execute([$nextAttempts, $row['id']]);
                $left = OTP_MAX_ATTEMPTS - $nextAttempts;
                $otpErrors[] = "Incorrect code. $left attempt(s) left.";
                $pending = otp_find_pending();
            }
        } else {
            $data = json_decode($row['payload'], true);
            try {
                $chk = db()->prepare('SELECT COUNT(*) FROM students WHERE LOWER(email) = LOWER(?)');
                $chk->execute([$data['email']]);
                if ((int)$chk->fetchColumn() > 0) {
                    $otpErrors[] = 'That email was registered by someone else while you were verifying. Please sign up again.';
                    otp_clear_pending();
                } else {
                    db()->prepare(
                        'INSERT INTO students (full_name, email, birthday, program, year_section, password_hash, has_existing_scholarship, existing_provider_name, existing_scholarship_title, existing_scholarship_start_year, existing_scholarship_end_year, privacy_accepted_at, privacy_policy_version) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute([
                        $data['full_name'], $data['email'], $data['birthday'],
                        $data['program'], $data['year_section'], $data['password_hash'],
                        (int)($data['has_existing_scholarship'] ?? 0), $data['existing_provider_name'] ?? null,
                        $data['existing_scholarship_title'] ?? null, $data['existing_scholarship_start_year'] ?? null,
                        $data['existing_scholarship_end_year'] ?? null, $data['privacy_accepted_at'] ?? date('Y-m-d H:i:s'),
                        $data['privacy_policy_version'] ?? '1.0',
                    ]);
                    otp_clear_pending();
                    $_SESSION['prefill_email'] = $data['email'];   // used to pre-fill the log-in form
                    flash('success', 'Account created and email verified! Your log-in details are filled in below. Just click Log In.');
                    redirect('student/account/auth.php?tab=login&created=1');
                }
            } catch (PDOException $ex) {
                $otpErrors[] = 'Could not create your account. Please try again.';
            }
        }

    /* ---------------- Sign up: resend the OTP ---------------- */
    } elseif ($formName === 'resend_otp') {
        $tab = 'signup';
        $row = otp_find_pending();
        if (!$row) {
            $otpErrors[] = 'Your verification session expired. Please sign up again.';
        } else {
            $waited = time() - strtotime($row['last_sent_at']);
            if ($waited < OTP_RESEND_COOLDOWN_SECONDS) {
                $otpErrors[] = 'Please wait ' . (OTP_RESEND_COOLDOWN_SECONDS - $waited) . ' second(s) before requesting a new code.';
            } else {
                $data = json_decode($row['payload'], true);
                $otp  = generate_otp();
                db()->prepare('UPDATE signup_otps SET otp_hash = ?, attempts = 0, expires_at = ?, last_sent_at = NOW() WHERE id = ?')
                    ->execute([password_hash($otp, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + OTP_TTL_MINUTES * 60), $row['id']]);
                [$sent, $mailErr] = send_otp_email($data['email'], $data['full_name'], $otp);
                if ($sent) {
                    $otpInfo = 'A new code was sent to ' . $data['email'] . '.';
                } else {
                    error_log('VeriScholar OTP resend failed: ' . $mailErr);
                    $otpErrors[] = 'We could not resend the code right now. Please try again shortly.';
                }
            }
        }
        $pending = otp_find_pending();

    /* ---------------- Sign up: cancel / start over ---------------- */
    } elseif ($formName === 'cancel_signup') {
        otp_clear_pending();
        $pending = null;
        $tab = 'signup';

    /* ---------------- Log in ---------------- */
    } else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $pwd = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $loginError = 'Please enter a valid email address.';
        } elseif (login_locked('student', $email)) {
            $loginError = 'Too many failed attempts. Please wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.';
        } else {
            $st = db()->prepare('SELECT * FROM students WHERE LOWER(email) = LOWER(?) LIMIT 1');
            $st->execute([$email]);
            $user = $st->fetch();
            if ($user && password_verify($pwd, $user['password_hash'])) {
                clear_failed_logins('student', $email);
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
                $_SESSION['student_id'] = (int)$user['id'];
                $next = (string)($_SESSION['after_login'] ?? '');
                unset($_SESSION['after_login']);
                // Only follow paths inside the student area of this site
                if ($next !== '' && str_starts_with($next, BASE_URL . '/student/')) {
                    header('Location: ' . $next);
                    exit;
                }
                redirect('student/applications/home.php');
            }
            record_failed_login('student', $email);
            $loginError = 'Incorrect email or password.';
        }
        $tab = 'login';
    }
}

// Pre-fill for the log-in form right after a new account was created (read once)
$prefillEmail = '';
if ($tab === 'login' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $prefillEmail = (string)($_SESSION['prefill_email'] ?? '');
}
unset($_SESSION['prefill_email']);

// Live countdown values for the verification step (seconds left)
$otpSecondsLeft    = 0;
$resendSecondsLeft = 0;
if ($pending) {
    $otpSecondsLeft    = max(0, strtotime($pending['expires_at']) - time());
    $resendSecondsLeft = max(0, OTP_RESEND_COOLDOWN_SECONDS - (time() - strtotime($pending['last_sent_at'])));
}
$extraScripts = '<script src="' . url('assets/js/auth.js') . '?v=' . APP_ASSET_VERSION . '"></script>';

$pageTitle = $tab === 'signup' ? 'Create Account' : 'Log In';
$area = 'student';
$nav  = 'login';
require __DIR__ . '/../../includes/layout/header.php';
$pwHint    = 'At least 8 characters, with one uppercase letter and two numbers.';
$verifying = ($tab === 'signup' && $pending);
$cardClass = ($tab === 'signup' && !$pending) ? 'auth-card auth-wide' : 'auth-card';
?>
<div class="panel <?= $cardClass ?>">
    <div class="auth-head">
        <img class="logo" src="<?= url('images/PUPLogo.png') ?>" alt="PUP Logo" onerror="this.style.display='none'">
        <?php if ($verifying): ?>
            <h1 class="auth-title">Verify Your Email</h1>
            <p class="auth-sub">We sent a 6-digit code to<br><strong><?= e(json_decode($pending['payload'], true)['email'] ?? '') ?></strong></p>
        <?php elseif ($tab === 'signup'): ?>
            <h1 class="auth-title">Create Student Account</h1>
            <p class="auth-sub">Register once, then apply to any scholarship.</p>
        <?php else: ?>
            <h1 class="auth-title">Student Log In</h1>
            <p class="auth-sub"><?= !empty($_SESSION['after_login']) ? 'Log in to continue with your scholarship application.' : 'Log in with your email and password.' ?></p>
        <?php endif; ?>
    </div>

    <?php if ($verifying): ?>
    <!-- ======================= OTP VERIFICATION STEP ======================= -->
    <?php if ($otpInfo): ?><div class="alert alert-success small"><?= e($otpInfo) ?></div><?php endif; ?>
    <?php if ($otpErrors): ?>
        <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($otpErrors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="verify_otp">
        <div class="mb-3">
            <label class="form-label" for="otp">Verification Code</label>
            <input class="form-control form-control-lg text-center" style="letter-spacing:.5em;font-weight:700" id="otp" name="otp"
                   inputmode="numeric" pattern="[0-9]*" maxlength="<?= OTP_LENGTH ?>" autocomplete="one-time-code" required autofocus>
            <div class="otp-timer" id="otpTimer" data-seconds="<?= (int)$otpSecondsLeft ?>" role="timer" aria-live="off">
                <i class="bi bi-clock-history"></i>
                <span id="otpTimerText">Code expires in <strong id="otpTimerValue">--:--</strong></span>
            </div>
            <div class="form-text">The code is valid for <?= OTP_TTL_MINUTES ?> minutes after it was sent.</div>
        </div>
        <button class="btn btn-pup w-100" id="otpVerifyBtn">Verify &amp; Create Account</button>
    </form>

    <div class="d-flex gap-2 mt-2">
        <form method="post" class="flex-fill">
            <?= csrf_field() ?>
            <input type="hidden" name="form" value="resend_otp">
            <button class="btn btn-outline-pup btn-sm w-100" id="otpResendBtn" data-cooldown="<?= (int)$resendSecondsLeft ?>">Resend Code</button>
        </form>
        <form method="post" class="flex-fill">
            <?= csrf_field() ?>
            <input type="hidden" name="form" value="cancel_signup">
            <button class="btn btn-outline-secondary btn-sm w-100">Use a different email</button>
        </form>
    </div>

    <?php elseif ($tab === 'signup'): ?>
    <!-- ======================= SIGN UP ======================= -->
    <?php if ($errors): ?>
        <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post" novalidate id="signupForm">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="signup">
        <div class="row g-3">
            <div class="col-12"><div class="auth-group">Student Information</div></div>
            <div class="col-12">
                <label class="form-label" for="full_name">Full Name</label>
                <input class="form-control" id="full_name" name="full_name" required maxlength="150" value="<?= e($old['full_name']) ?>" placeholder="Juan Dela Cruz">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="birthday">Birthday</label>
                <input class="form-control" type="date" id="birthday" name="birthday" required max="<?= date('Y-m-d', strtotime('-1 day')) ?>" value="<?= e($old['birthday']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="program">Program</label>
                <input class="form-control" id="program" name="program" required maxlength="100" value="<?= e($old['program']) ?>" placeholder="BSIT">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="year_section">Year and Section</label>
                <input class="form-control" id="year_section" name="year_section" required maxlength="30" value="<?= e($old['year_section']) ?>" placeholder="3-2">
            </div>

            <div class="col-12 mt-3">
                <label class="form-label" for="has_existing_scholarship">Do you currently have an existing scholarship?</label>
                <select class="form-select" id="has_existing_scholarship" name="has_existing_scholarship">
                    <option value="0" <?= $old['has_existing_scholarship'] === '0' ? 'selected' : '' ?>>No</option>
                    <option value="1" <?= $old['has_existing_scholarship'] === '1' ? 'selected' : '' ?>>Yes</option>
                </select>
            </div>
            <div id="existing-scholarship-fields" class="row g-3 <?= $old['has_existing_scholarship'] === '1' ? '' : 'd-none' ?>">
                <div class="col-md-6"><label class="form-label" for="existing_provider_name">Scholarship Provider Name</label><input class="form-control" id="existing_provider_name" name="existing_provider_name" value="<?= e($old['existing_provider_name']) ?>"></div>
                <div class="col-md-6"><label class="form-label" for="existing_scholarship_title">Scholarship Title</label><input class="form-control" id="existing_scholarship_title" name="existing_scholarship_title" value="<?= e($old['existing_scholarship_title']) ?>"></div>
                <div class="col-md-6"><label class="form-label" for="existing_scholarship_start_year">Start Year</label><input class="form-control" type="number" min="1900" max="2100" id="existing_scholarship_start_year" name="existing_scholarship_start_year" value="<?= e($old['existing_scholarship_start_year']) ?>"></div>
                <div class="col-md-6"><label class="form-label" for="existing_scholarship_end_year">End Year</label><input class="form-control" type="number" min="1900" max="2100" id="existing_scholarship_end_year" name="existing_scholarship_end_year" value="<?= e($old['existing_scholarship_end_year']) ?>"></div>
            </div>
            <div class="col-12 mt-4"><div class="auth-group">Account Details</div></div>
            <div class="col-12">
                <label class="form-label" for="email">Email Address</label>
                <input class="form-control" type="email" id="email" name="email" required maxlength="190" value="<?= e($old['email']) ?>" placeholder="juandelacruz@gmail.com">
                <div class="form-text">A 6-digit verification code will be sent to this email.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password">Password</label>
                <input class="form-control" type="password" id="password" name="password" required autocomplete="new-password">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password2">Confirm Password</label>
                <input class="form-control" type="password" id="password2" name="password2" required autocomplete="new-password">
            </div>
            <div class="col-12"><div class="form-text mt-0"><?= e($pwHint) ?></div></div>
        </div>
        <section class="privacy-consent mt-4" aria-labelledby="privacy-title">
            <div class="privacy-consent-heading">
                <span class="privacy-icon"><i class="bi bi-shield-lock-fill"></i></span>
                <div><h2 id="privacy-title">Data Privacy Notice &amp; Terms of Use</h2><p>Read the complete notice before creating your account.</p></div>
            </div>
            <div class="privacy-scroll-box" id="privacyScrollBox" tabindex="0" role="region" aria-label="VeriScholar Data Privacy Notice. Scroll to the bottom to enable the agreement checkbox.">
                <h3>1. Information we collect</h3>
                <p>When you create an account or use VeriScholar, you may provide personal information such as your name, birthday, email address, academic program, year and section, scholarship information, and documents required for an application. The system may also keep application status, submission records, and basic account activity needed to operate and protect the service.</p>
                <h3>2. Why we use your information</h3>
                <p>Your information is used to create and manage your account, receive and review scholarship applications, verify submitted requirements, communicate application updates, prepare complete application records, and maintain the security and proper operation of VeriScholar.</p>
                <h3>3. Who may access or receive information</h3>
                <p>Access is limited to authorized Office of Student Affairs and Services (OSAS) personnel who need the information to perform their duties. Relevant application details and documents may be shared with the scholarship provider when an application is forwarded for provider evaluation. Information may also be processed by technical service providers supporting system hosting or email delivery, subject to appropriate safeguards.</p>
                <h3>4. Document handling and accuracy</h3>
                <p>You are responsible for submitting accurate, complete, and legitimate information and documents. Submit only documents required for the scholarship process. Do not upload another person’s information unless you are authorized to do so.</p>
                <h3>5. Storage and retention</h3>
                <p>Information is stored in the system and retained only for as long as needed for scholarship administration, legitimate operational purposes, and applicable University records-retention requirements. Access should be protected through appropriate administrative and technical safeguards.</p>
                <h3>6. Your data privacy rights</h3>
                <p>Subject to applicable law and University procedures, you may request access to or correction of your personal information, ask questions about its use, or raise a privacy concern with the OSAS office. Some records may need to be retained where required for official scholarship or institutional purposes.</p>
                <h3>7. Responsible use of VeriScholar</h3>
                <p>Keep your login credentials private, sign out when using a shared device, and notify OSAS if you believe your account or submitted information has been accessed improperly. Do not attempt to access records that do not belong to you.</p>
                <h3>8. Updates to this notice</h3>
                <p>This notice may be updated when the system’s processes or applicable requirements change. The current version will be presented in the account registration process. This notice is intended to explain the system’s handling of information and does not replace any official PUP or OSAS privacy policy.</p>
                <p class="privacy-law-note">This notice is guided by the principles of the Philippine Data Privacy Act of 2012 (Republic Act No. 10173).</p>
                <div class="privacy-end-marker"><i class="bi bi-check2-circle"></i> End of Data Privacy Notice</div>
            </div>
            <div class="privacy-scroll-hint" id="privacyScrollHint"><i class="bi bi-arrow-down-circle"></i> Scroll inside the notice to the very bottom to continue.</div>
            <label class="privacy-check-row" for="privacy_ack">
                <input type="checkbox" id="privacy_ack" name="privacy_ack" value="1" required disabled>
                <span>I have read and understood the full Data Privacy Notice and agree to the collection and processing of my information for the scholarship application purposes explained above.</span>
            </label>
        </section>
        <button class="btn btn-pup w-100 mt-4" id="createAccountBtn" disabled>Create Account</button>
    </form>
    <div class="auth-switch">Already have an account? <a href="<?= url('student/account/auth.php?tab=login') ?>">Log in</a></div>

    <?php else: ?>
    <!-- ======================= LOG IN ======================= -->
    <?php if ($loginError): ?><div class="alert alert-danger py-2"><?= e($loginError) ?></div><?php endif; ?>
    <form method="post" novalidate id="loginForm" data-prefill="<?= $prefillEmail !== '' ? '1' : '0' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="login">
        <div class="mb-3">
            <label class="form-label" for="l_email">Email Address</label>
            <input class="form-control" type="email" id="l_email" name="email" required autofocus autocomplete="email"
                   value="<?= e($_POST['email'] ?? $prefillEmail) ?>">
        </div>
        <div class="mb-3">
            <label class="form-label" for="l_password">Password</label>
            <input class="form-control" type="password" id="l_password" name="password" required autocomplete="current-password">
        </div>
        <div class="text-end mb-3"><a class="small" href="<?= url('student/account/forgot_password.php') ?>">Forgot Password?</a></div>
        <button class="btn btn-pup w-100">Log In</button>
    </form>
    <div class="auth-switch">No account yet? <a href="<?= url('student/account/auth.php?tab=signup') ?>">Create an account</a></div>
    <?php endif; ?>
</div>
<p class="text-center small mt-3"><a href="<?= url('student/applications/home.php') ?>">&larr; Back to scholarships</a></p>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var choice = document.getElementById('has_existing_scholarship');
    var fields = document.getElementById('existing-scholarship-fields');
    if (choice && fields) choice.addEventListener('change', function () { fields.classList.toggle('d-none', choice.value !== '1'); });

    var privacyBox = document.getElementById('privacyScrollBox');
    var privacyCheck = document.getElementById('privacy_ack');
    var privacyHint = document.getElementById('privacyScrollHint');
    var createBtn = document.getElementById('createAccountBtn');
    if (privacyBox && privacyCheck && privacyHint && createBtn) {
        var reachedEnd = false;
        var checkPrivacyScroll = function () {
            if (reachedEnd) return;
            if (privacyBox.scrollTop + privacyBox.clientHeight >= privacyBox.scrollHeight - 12) {
                reachedEnd = true;
                privacyCheck.disabled = false;
                privacyHint.classList.add('is-complete');
                privacyHint.innerHTML = '<i class="bi bi-check-circle-fill"></i> You reached the end. You may now confirm that you have read the notice.';
            }
        };
        privacyBox.addEventListener('scroll', checkPrivacyScroll);
        privacyBox.addEventListener('keydown', function (event) {
            if (event.key === 'End' || event.key === 'PageDown') setTimeout(checkPrivacyScroll, 0);
        });
        privacyCheck.addEventListener('change', function () { createBtn.disabled = !(reachedEnd && privacyCheck.checked); });
    }
});
</script>
<?php require __DIR__ . '/../../includes/layout/footer.php'; ?>