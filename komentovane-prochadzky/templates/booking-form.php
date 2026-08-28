<?php defined('ABSPATH') || exit; ?>

<div class="kp-booking-wrap" id="kp-booking-wrap">

    <!-- Krok 1: Výber termínu -->
    <div class="kp-step" id="kp-step-1">
        <h3 class="kp-step-title">Vyberte termín</h3>
        <div id="kp-walks-list" class="kp-walks-list">
            <div class="kp-loading">Načítavam termíny…</div>
        </div>
    </div>

    <!-- Krok 2: Formulár -->
    <div class="kp-step" id="kp-step-2" style="display:none;">
        <h3 class="kp-step-title">Vaše údaje</h3>
        <div class="kp-selected-walk-info" id="kp-selected-info"></div>

        <form id="kp-booking-form" novalidate>
            <input type="hidden" name="walk_id" id="kp_walk_id">

            <div class="kp-form-row kp-form-two-col">
                <div class="kp-field">
                    <label for="kp_first_name">Meno *</label>
                    <input type="text" id="kp_first_name" name="first_name" required autocomplete="given-name">
                </div>
                <div class="kp-field">
                    <label for="kp_last_name">Priezvisko *</label>
                    <input type="text" id="kp_last_name" name="last_name" required autocomplete="family-name">
                </div>
            </div>

            <div class="kp-form-row kp-form-two-col">
                <div class="kp-field">
                    <label for="kp_email">Email *</label>
                    <input type="email" id="kp_email" name="email" required autocomplete="email">
                </div>
                <div class="kp-field">
                    <label for="kp_phone">Telefón *</label>
                    <input type="tel" id="kp_phone" name="phone" required autocomplete="tel" placeholder="+421 900 000 000">
                </div>
            </div>

            <div class="kp-form-row">
                <div class="kp-field kp-field-narrow">
                    <label for="kp_num_people">Počet osôb *</label>
                    <select id="kp_num_people" name="num_people">
                        <?php for ($i = 1; $i <= 10; $i++): ?>
                            <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="kp-price-display">
                    Cena spolu: <strong id="kp-price-total"><?php echo esc_html(KP_Pricing::format(KP_Pricing::base())); ?> €</strong>
                </div>
            </div>

            <div class="kp-form-notice">
                Po odoslaní formulára budete presmerovaní na platbu cez <strong>darujme.sk</strong>.
                Do poznámky uveďte Vaše meno a dátum prechádzky.
            </div>

            <div class="kp-form-actions">
                <button type="button" class="kp-btn kp-btn-outline" id="kp-back-btn">← Späť</button>
                <button type="submit" class="kp-btn kp-btn-primary" id="kp-submit-btn">Prihlásiť sa</button>
            </div>

            <div class="kp-form-error" id="kp-form-error" style="display:none;"></div>
        </form>
    </div>

    <!-- Krok 3: Potvrdenie -->
    <div class="kp-step" id="kp-step-3" style="display:none;">
        <div class="kp-success">
            <div class="kp-success-icon">&#10003;</div>
            <h3>Rezervácia prijatá!</h3>
            <p id="kp-success-msg"></p>
            <div class="kp-payment-box">
                <p><strong>Suma na úhradu:</strong> <span id="kp-success-price"></span></p>
                <p>Dokončite registráciu zaplatením cez darujme.sk.<br>
                Do poznámky uveďte Vaše meno a dátum prechádzky.</p>
                <a id="kp-darujme-btn" href="#" class="kp-btn kp-btn-primary" target="_blank" rel="noopener">
                    Zaplatiť cez darujme.sk →
                </a>
            </div>
        </div>
    </div>

</div>
