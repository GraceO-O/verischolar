<?php
require_once __DIR__ . '/../../config/config.php';
$pageTitle = 'Home';
$area = 'student';
$nav  = 'home';

$scholarships = db()->query(
    "SELECT * FROM scholarships
     ORDER BY (status = 'open' AND (deadline >= CURRENT_DATE OR reopened = 1)) DESC, deadline ASC, created_at DESC"
)->fetchAll();
$reqsBy = requirements_by_scholarship();

$payload = [];
foreach ($scholarships as $s) {
    $payload[(int)$s['id']] = scholarship_payload($s, $reqsBy[(int)$s['id']] ?? []);
}
$vs = ['mode' => 'student', 'loggedIn' => student_logged_in(), 'authUrl' => url('student/account/auth.php'), 'scholarships' => $payload];
$extraScripts = '<script>window.VS = '
    . json_encode($vs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)
    . ';</script>';

$mode = 'student';
require __DIR__ . '/../../includes/layout/header.php';
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&display=swap');
.vs-heading {
    margin-bottom: 2rem;
    padding: 1rem 0 1.75rem;
    border-bottom: 1px solid #ddd8cf;
}
.vs-heading h1 {
    margin: 0 0 .5rem;
    font-family: "Playfair Display", Georgia, serif;
    font-size: clamp(1.75rem, 3vw, 2.25rem);
    font-weight: 700;
    line-height: 1.15;
    color: #5c1414;
}
.vs-heading p {
    margin: 0;
    font-size: 1rem;
    line-height: 1.6;
    color: #5f5a55;
}
</style>

<div class="vs-heading">
    <h1>Available Scholarships</h1>
    <p>Choose a scholarship, review the requirements, and submit your documents online.</p>
</div>
<?php require __DIR__ . '/../../includes/scholarships/grid.php'; ?>
<?php require __DIR__ . '/../../includes/layout/about_help.php'; ?>
<?php require __DIR__ . '/../../includes/layout/footer.php'; ?>