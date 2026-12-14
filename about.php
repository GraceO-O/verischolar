<?php
require_once __DIR__ . '/config/config.php';
$pageTitle = 'About VeriScholar';
$area = student_logged_in() ? 'student' : (staff_logged_in() ? 'staff' : 'public');
$nav = '';
/* ?embed=1 returns only the page content (no header/footer) so index.php can show it inside a modal. */
$embed = isset($_GET['embed']);

/* Development Team: name, position, and photo file name (without extension).
   Photos go in images/team/ (e.g. images/team/eula.jpg). Accepted: jpg, jpeg, png, webp. Best shape: 4:5. */
$team = [
    ['name' => 'Pauline May L. Cuevas',    'position' => 'Documentation & QA',   'photo' => 'pau'],
    ['name' => 'Grace A. Gutierrez',       'position' => 'Lead Developer',       'photo' => 'grace'],
    ['name' => 'Lance Jerich M. Macaspac', 'position' => 'Database Administrator', 'photo' => 'jerich'],
    ['name' => 'Eula Mae R. Malijan',      'position' => 'Backend Developer',    'photo' => 'eula'],
    ['name' => 'Shyra Mae M. Rubianes',    'position' => 'Frontend Developer',   'photo' => 'shy'],
];

/* Application process: shown as a four-step flow. */
$steps = [
    ['title' => 'Submitted',              'text' => 'The student completes the application form and uploads the requirements.'],
    ['title' => 'Under Review',           'text' => 'OSAS opens the application and checks the documents. A document that needs correction is returned to the student, and the application stays under review.'],
    ['title' => 'Requirements Verified',  'text' => 'OSAS has checked and verified all required documents of the application.'],
    ['title' => 'Forwarded to Providers', 'text' => 'The applicant record is marked as forwarded only after OSAS successfully sends it to the scholarship provider.'],
];

/* What the system does: icon (Bootstrap Icons), heading, description. */
$features = [
    ['icon' => 'bi-mortarboard-fill', 'title' => 'For students',   'text' => 'Students can browse available scholarships, review the requirements, and submit their application and documents online. They can follow the status of each application and are notified when a document needs correction.'],
    ['icon' => 'bi-building-fill',    'title' => 'For OSAS',       'text' => 'OSAS staff can manage scholarship categories and requirements, review submitted documents, request corrections, and prepare complete applicant records for scholarship providers.'],
    ['icon' => 'bi-bell-fill',        'title' => 'Communication',  'text' => 'Updates on requirements, application status, and scholarship results are delivered through in-system notifications and email, so students receive the same information from OSAS at the same time.'],
];

if (!$embed) { require __DIR__ . '/includes/layout/header.php'; }
?>
<style>
/* About page: self-contained palette (soft wine + muted gold on warm neutrals) so it looks the same on the page and inside the modal */
.about-wrap { --ab-wine: #5a2328; --ab-wine-deep: #44191d; --ab-gold: #c4a35a; --ab-gold-soft: #e6d29a; --ab-text: #3f3935; --ab-muted: #6f6760; --ab-cream: #f6f0e6; --ab-line: #e6ddd0; max-width: 1000px; margin: 0 auto 2.5rem; }
body.area-public .about-wrap { padding: 1.5rem 1rem 0; }

/* Hero */
.about-hero { position: relative; overflow: hidden; background: linear-gradient(135deg, #4a1d21 0%, #5a2328 60%, #66302f 100%); color: #fff; border-radius: 14px; border-bottom: 4px solid var(--ab-gold); padding: 2rem 2.25rem 2.1rem; box-shadow: 0 2px 8px rgba(40, 20, 20, .12); display: grid; grid-template-columns: minmax(0, 1fr) 190px; gap: 2rem; align-items: center; }
.about-hero::before { content: ""; position: absolute; right: -60px; top: -80px; width: 260px; height: 260px; border: 1px solid rgba(230, 210, 154, .28); border-radius: 50%; }
.about-hero::after { content: ""; position: absolute; right: -20px; top: -40px; width: 180px; height: 180px; border: 1px solid rgba(255, 255, 255, .1); border-radius: 50%; }
.about-hero > * { position: relative; z-index: 1; }
.about-hero h1 { font-family: var(--serif, Georgia, serif); font-weight: 400; font-size: 2.1rem; letter-spacing: .005em; margin: 0; color: #fff; }
.about-hero .rule { width: 52px; height: 3px; background: var(--ab-gold); margin: .85rem 0 1.1rem; }
.about-hero p { margin: 0 0 .95rem; max-width: 820px; font-size: 1.02rem; line-height: 1.85; color: rgba(255, 255, 255, .92); }
.about-hero p:last-of-type { margin-bottom: 0; }

.hero-chips { display: flex; flex-wrap: wrap; gap: .55rem; margin-top: 1.25rem; }
.hero-chip { display: inline-flex; align-items: center; gap: .45rem; font-size: .74rem; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; color: var(--ab-gold-soft); border: 1px solid rgba(230, 210, 154, .5); border-radius: 4px; padding: .35rem .7rem; background: rgba(255, 255, 255, .06); }

/* Seal */
.hero-seal { display: grid; place-items: center; }
.seal { position: relative; width: 140px; height: 140px; border-radius: 50%; display: grid; place-items: center; border: 1px solid rgba(230, 210, 154, .4); }
.seal::before { content: ""; position: absolute; inset: 10px; border-radius: 50%; border: 1px solid rgba(255, 255, 255, .16); }
.seal-core { width: 76px; height: 76px; border-radius: 50%; display: grid; place-items: center; background: linear-gradient(145deg, #dcc17c, #b8923a); color: var(--ab-wine-deep); font-size: 2.2rem; box-shadow: 0 0 0 6px rgba(230, 210, 154, .16), 0 6px 14px rgba(0, 0, 0, .28); }

/* Cards */
.about-card { margin-top: 2rem; background: #fff; border: 1px solid var(--ab-line); border-top: 3px solid var(--ab-wine); border-radius: 14px; padding: 1.6rem 1.6rem 1.75rem; box-shadow: 0 1px 4px rgba(40, 20, 20, .06); }
.about-card h2 { font-family: var(--serif, Georgia, serif); font-weight: 400; font-size: 1.5rem; color: var(--ab-wine-deep); margin: 0; padding-bottom: .55rem; border-bottom: 1px solid var(--ab-line); }
.about-card h2::after { content: ""; display: block; width: 44px; height: 2px; background: var(--ab-gold); margin-top: .55rem; margin-bottom: -.6rem; }
.card-intro { color: var(--ab-muted); font-size: .98rem; line-height: 1.75; margin: 1.1rem 0 1.6rem; max-width: 740px; }

/* Process flow */
.flow { list-style: none; margin: 1.6rem 0 0; padding: 0; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
.flow-step { position: relative; text-align: center; padding: 0 .5rem; }
.flow-step::before { content: ""; position: absolute; top: 21px; left: calc(-50% + 21px); width: calc(100% - 42px); height: 2px; background: var(--ab-line); }
.flow-step:first-child::before { display: none; }
.flow-num { position: relative; z-index: 1; width: 42px; height: 42px; margin: 0 auto .75rem; border-radius: 50%; background: var(--ab-wine); color: #fff; font-weight: 700; display: grid; place-items: center; box-shadow: 0 0 0 4px #fff; }
.flow-step:last-child .flow-num { background: var(--ab-gold); color: var(--ab-wine-deep); }
.flow-title { font-family: var(--serif, Georgia, serif); font-weight: 400; font-size: 1.1rem; color: var(--ab-wine-deep); margin: 0 0 .35rem; }
.flow-text { font-size: .92rem; line-height: 1.65; color: var(--ab-muted); margin: 0; }

/* Feature rows */
.about-row { display: grid; grid-template-columns: 56px 150px minmax(0, 1fr); gap: 0 1.25rem; align-items: start; padding: 1.2rem 0; border-bottom: 1px solid var(--ab-line); }
.about-row:last-child { border-bottom: 0; padding-bottom: 0; }
.about-icon { width: 50px; height: 50px; border-radius: 12px; background: var(--ab-cream); color: var(--ab-wine); display: grid; place-items: center; font-size: 1.4rem; border: 1px solid #e8dcc0; }
.about-row h3 { font-family: var(--serif, Georgia, serif); font-weight: 400; font-size: 1.2rem; line-height: 1.5; color: var(--ab-wine-deep); margin: .6rem 0 0; }
.about-row p { margin: 0; font-size: 1rem; line-height: 1.8; color: var(--ab-text); }

/* Team: five equal columns. Name gets a fixed two-line slot (centered) so every position sits on the same line */
.team-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1.5rem 1.1rem; }
.team-member { margin: 0; text-align: center; min-width: 0; }
.team-photo { position: relative; width: 100%; aspect-ratio: 4 / 5; overflow: hidden; background: #efe9df; border: 1px solid var(--ab-line); border-bottom: 3px solid var(--ab-wine); border-radius: 10px; display: grid; place-items: center; color: #bdb3a2; font-size: 3rem; }
.team-photo img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center top; }
.team-member figcaption { padding: 0 .15rem; }
.team-name { font-family: var(--serif, Georgia, serif); font-size: .95rem; line-height: 1.3; height: 2.6em; color: var(--ab-wine-deep); margin: .8rem 0 .3rem; display: flex; align-items: center; justify-content: center; text-wrap: balance; }
.team-position { display: flex; align-items: flex-start; justify-content: center; min-height: 2.7em; margin: 0; padding-top: .45rem; border-top: 1px solid var(--ab-line); font-family: inherit; font-size: .74rem; font-weight: 700; line-height: 1.35; letter-spacing: .07em; text-transform: uppercase; color: var(--ab-wine); text-wrap: balance; }

@media (max-width: 991.98px) {
    .team-grid { display: flex; flex-wrap: wrap; justify-content: center; }
    .team-member { width: calc((100% - 2.2rem) / 3); }
}
@media (max-width: 767.98px) {
    .about-hero { grid-template-columns: 1fr; padding: 1.5rem 1.25rem; }
    .about-hero h1 { font-size: 1.7rem; }
    .about-hero p { font-size: .98rem; }
    .hero-seal { display: none; }
    .flow { grid-template-columns: 1fr; gap: 1.25rem; }
    .flow-step { display: grid; grid-template-columns: 42px 1fr; gap: 0 .9rem; text-align: left; padding: 0; }
    .flow-step::before { top: -1.25rem; left: 20px; width: 2px; height: 1.25rem; }
    .flow-num { margin: 0; grid-row: 1 / span 2; }
    .about-row { grid-template-columns: 50px 1fr; gap: .25rem 1rem; }
    .about-row h3 { margin-top: .8rem; }
    .about-row p { grid-column: 1 / -1; margin-top: .5rem; }
}
@media (max-width: 575.98px) {
    .team-member { width: calc((100% - 1.1rem) / 2); }
}
</style>

<div class="about-wrap">
    <div class="about-hero">
        <div>
            <h1>What is VeriScholar?</h1>
            <div class="rule" aria-hidden="true"></div>
            <p>VeriScholar is an AI-assisted scholarship application and document verification system developed for the Office of Student Affairs and Services (OSAS) of the Polytechnic University of the Philippines – Sto. Tomas Campus. It brings scholarship announcements, requirements, application submission, and document review into one web platform.</p>
            <p>Students can view available scholarships, submit their requirements online, track the status of their applications, and receive notifications when a document needs correction. OSAS can manage scholarships and requirements, review submitted documents, and prepare complete applicant records before they are forwarded to the scholarship providers. Final verification and scholarship decisions remain with the providers.</p>
            <div class="hero-chips">
                <span class="hero-chip"><i class="bi bi-send-fill" aria-hidden="true"></i> Apply online</span>
                <span class="hero-chip"><i class="bi bi-activity" aria-hidden="true"></i> Track status</span>
                <span class="hero-chip"><i class="bi bi-bell-fill" aria-hidden="true"></i> Get notified</span>
            </div>
        </div>
        <div class="hero-seal" aria-hidden="true">
            <div class="seal"><div class="seal-core"><i class="bi bi-patch-check-fill"></i></div></div>
        </div>
    </div>

    <section class="about-card" aria-labelledby="about-flow-title">
        <h2 id="about-flow-title">From application to forwarding</h2>
        <p class="card-intro">An application in VeriScholar moves through these four status, and students can check the current status of their application at any time.</p>
        <ol class="flow">
            <?php foreach ($steps as $i => $s): ?>
                <li class="flow-step">
                    <div class="flow-num"><?= $i + 1 ?></div>
                    <div>
                        <h3 class="flow-title"><?= e($s['title']) ?></h3>
                        <p class="flow-text"><?= e($s['text']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="about-card" aria-labelledby="about-do-title">
        <h2 id="about-do-title">What the system does</h2>
        <div style="margin-top:1rem">
            <?php foreach ($features as $f): ?>
                <div class="about-row">
                    <div class="about-icon"><i class="bi <?= e($f['icon']) ?>" aria-hidden="true"></i></div>
                    <h3><?= e($f['title']) ?></h3>
                    <p><?= e($f['text']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="about-card" aria-labelledby="about-team-title">
        <h2 id="about-team-title">Development Team</h2>
        <p class="card-intro">VeriScholar was developed as a capstone project by the following Bachelor of Science in Information Technology students of the Polytechnic University of the Philippines – Sto. Tomas Campus.</p>
        <div class="team-grid">
            <?php foreach ($team as $m):
                $photo = '';
                foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                    if (is_file(__DIR__ . '/images/team/' . $m['photo'] . '.' . $ext)) {
                        $photo = 'images/team/' . $m['photo'] . '.' . $ext;
                        break;
                    }
                }
            ?>
                <figure class="team-member">
                    <div class="team-photo">
                        <i class="bi bi-person-fill" aria-hidden="true"></i>
                        <?php if ($photo): ?>
                            <img src="<?= url($photo) ?>" alt="<?= e($m['name']) ?>" loading="lazy">
                        <?php endif; ?>
                    </div>
                    <figcaption>
                        <div class="team-name"><?= e($m['name']) ?></div>
                        <p class="team-position"><?= e($m['position']) ?></p>
                    </figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php if (!$embed) { require __DIR__ . '/includes/layout/footer.php'; } ?>