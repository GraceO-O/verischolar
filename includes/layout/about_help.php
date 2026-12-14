<?php if (isset($area) && in_array($area, ['public', 'student'], true)): ?>
<style>
    .about-help-fab {
        position: fixed !important;
        right: 28px !important;
        left: auto !important;
        bottom: 28px !important;
        top: auto !important;
        z-index: 2000 !important;
        width: 58px !important;
        height: 58px !important;
        min-width: 58px !important;
        min-height: 58px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        box-sizing: border-box !important;
        border-radius: 50% !important;
        border: 3px solid #f2d36f !important;
        outline: 2px solid rgba(122, 31, 31, .22);
        outline-offset: 3px;
        background: linear-gradient(145deg, #92272b 0%, #64151a 100%) !important;
        color: #fff !important;
        box-shadow: 0 7px 20px rgba(45, 12, 12, .30), inset 0 1px 2px rgba(255,255,255,.22) !important;
        text-decoration: none !important;
        font-family: Arial, sans-serif !important;
        font-size: 30px !important;
        font-weight: 700 !important;
        line-height: 1 !important;
        padding: 0 !important;
        transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
    }
    .about-help-fab:hover,
    .about-help-fab:focus-visible {
        color: #fff !important;
        background: linear-gradient(145deg, #a83237 0%, #741a20 100%) !important;
        transform: translateY(-3px) scale(1.04);
        box-shadow: 0 10px 25px rgba(45, 12, 12, .38), 0 0 0 5px rgba(197,160,45,.20) !important;
        outline: none;
    }
    .about-help-fab:active { transform: scale(.96); }
    .about-help-fab .about-help-mark {
        display: block;
        transform: translateY(-1px);
        text-shadow: 0 1px 2px rgba(0,0,0,.25);
    }
    @media (max-width: 575.98px) {
        .about-help-fab {
            right: 18px !important;
            bottom: 18px !important;
            width: 52px !important;
            height: 52px !important;
            min-width: 52px !important;
            min-height: 52px !important;
            font-size: 27px !important;
        }
    }
</style>
<a class="about-help-fab" href="<?= url('about.php') ?>" aria-label="What is VeriScholar?" title="What is VeriScholar?">
    <span class="about-help-mark" aria-hidden="true">?</span>
</a>
<?php endif; ?>
