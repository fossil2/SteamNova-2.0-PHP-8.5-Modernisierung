{block name="title" prepend}Alien-Mondschuss{/block}
{block name="content"}

<style>

:root {
    --og-bg-panel: rgba(13, 21, 32, 0.92);       /* Haupthintergrund */
    --og-bg-card: rgba(22, 34, 51, 0.85);        /* Kachel-Hintergrund */
    --og-bg-card-hover: rgba(30, 48, 72, 0.95);  /* Kachel Hover */
    --og-border: #2a4365;                        /* Rahmenfarbe */
    --og-accent: #00b4d8;                        /* Haupt-Akzentfarbe (Cyan/Blau wie OGame) */
    --og-accent-glow: rgba(0, 180, 216, 0.35);   /* Leuchteffekt */
    --og-dm-color: #9c0;                      /* Dunkle Materie / Kosten Farbe #b565f2 */
    --og-text-main: #e2e8f0;                     /* Haupttext */
    --og-text-muted: #94a3b8;                    /* Sekundärtext */
    --og-warning: #f59e0b;                       /* Warnung Orange */
    --og-danger: #ef4444;                        /* Fehler/Sperre Rot */
}

/* Container */
.alien-moon-wrapper {
    max-width: 780px;
    margin: 20px auto;
    background: var(--og-bg-panel);
    border: 1px solid var(--og-border);
    border-radius: 8px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.7), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    color: var(--og-text-main);
    overflow: hidden;
}

/* Header Leiste */
.alien-moon-header {
    background: linear-gradient(90deg, rgba(16, 30, 48, 0.95) 0%, rgba(28, 52, 82, 0.95) 50%, rgba(16, 30, 48, 0.95) 100%);
    padding: 14px 20px;
    border-bottom: 1px solid var(--og-accent);
    text-align: center;
    font-size: 16px;
    font-weight: 700;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    color: #fff;
    text-shadow: 0 0 10px var(--og-accent-glow);
}

.alien-moon-body {
    padding: 20px;
}

/* Status- & Systemmeldungen */
.alien-moon-alert {
    padding: 12px 16px;
    border-radius: 6px;
    margin-bottom: 18px;
    text-align: center;
    font-weight: 600;
    background: rgba(0, 0, 0, 0.4);
    border-left: 4px solid currentColor;
}

/* Info & Stats Box */
.alien-moon-intro {
    background: rgba(10, 16, 25, 0.6);
    border: 1px solid rgba(255, 255, 255, 0.06);
    border-radius: 6px;
    padding: 15px;
    text-align: center;
    line-height: 1.6;
    margin-bottom: 15px;
    font-size: 13px;
}

.alien-moon-stats {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 12px;
}

.stat-badge {
    background: rgba(0, 180, 216, 0.1);
    border: 1px solid rgba(0, 180, 216, 0.3);
    padding: 5px 12px;
    border-radius: 4px;
    font-size: 12px;
    color: var(--og-text-main);
}

.stat-badge strong {
    color: var(--og-accent);
}

/* Warnhinweis */
.alien-moon-warning {
    background: rgba(245, 158, 11, 0.1);
    border: 1px solid rgba(245, 158, 11, 0.35);
    color: var(--og-warning);
    padding: 10px 15px;
    border-radius: 6px;
    text-align: center;
    font-size: 12.5px;
    font-weight: 600;
    margin-bottom: 20px;
}

/* Paket-Auswahl Grid */
.alien-moon-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

/* Unsichtbarer Radio-Button + Kachel-Design */
.moon-package-card {
    position: relative;
    cursor: pointer;
    display: block;
}

.moon-package-card input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

.moon-card-inner {
    background: var(--og-bg-card);
    border: 1px solid var(--og-border);
    border-radius: 6px;
    padding: 16px;
    text-align: center;
    transition: all 0.25s ease;
    height: 100%;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.moon-package-card:hover .moon-card-inner {
    background: var(--og-bg-card-hover);
    border-color: var(--og-accent);
    transform: translateY(-2px);
}

/* Ausgewählter Zustand */
.moon-package-card input[type="radio"]:checked + .moon-card-inner {
    background: linear-gradient(180deg, rgba(0, 180, 216, 0.16) 0%, rgba(22, 34, 51, 0.95) 100%);
    border-color: var(--og-accent);
    box-shadow: 0 0 16px var(--og-accent-glow);
}

.moon-pkg-title {
    font-size: 15px;
    font-weight: 700;
    color: #fff;
    margin-bottom: 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

/* Kleiner Indikator-Punkt */
.moon-pkg-title::before {
    content: "";
    width: 10px;
    height: 10px;
    border-radius: 50%;
    border: 2px solid var(--og-text-muted);
    display: inline-block;
    transition: all 0.2s ease;
}

.moon-package-card input[type="radio"]:checked + .moon-card-inner .moon-pkg-title::before {
    border-color: var(--og-accent);
    background: var(--og-accent);
    box-shadow: 0 0 8px var(--og-accent);
}

.moon-pkg-details {
    list-style: none;
    padding: 0;
    margin: 0 0 14px 0;
    font-size: 12.5px;
    color: var(--og-text-muted);
}

.moon-pkg-details li {
    margin: 6px 0;
}

.moon-pkg-details span {
    color: var(--og-text-main);
    font-weight: 600;
}

.moon-pkg-cost {
	/* background: rgba(0, 0, 0, 0.35); border: 1px solid rgba(181, 101, 242, 0.25); */
    background: rgba(191, 255, 0, 0.08);
    padding: 8px;
    border-radius: 4px;
    font-weight: 700;
    font-size: 13.5px;
    color: var(--og-dm-color);
    border: 1px solid rgba(191, 255, 0, 0.25);
}

/* Footer / Submit Bereich */
.alien-moon-footer {
    text-align: center;
    padding-top: 10px;
    border-top: 1px solid rgba(255, 255, 255, 0.06);
}

.alien-moon-btn {
    background: linear-gradient(180deg, #0096c7 0%, #023e8a 100%);
    color: #fff;
    border: 1px solid var(--og-accent);
    padding: 12px 32px;
    font-size: 14px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    border-radius: 5px;
    cursor: pointer;
    box-shadow: 0 0 15px var(--og-accent-glow);
    transition: all 0.2s ease;
}

.alien-moon-btn:hover {
    background: linear-gradient(180deg, #00b4d8 0%, #0077b6 100%);
    box-shadow: 0 0 22px rgba(0, 180, 216, 0.65);
    transform: translateY(-1px);
}

.alien-moon-btn:active {
    transform: translateY(1px);
}

.status-locked {
    display: inline-block;
    padding: 10px 20px;
    border-radius: 5px;
    font-weight: 600;
    font-size: 13px;
    background: rgba(239, 68, 68, 0.12);
    border: 1px solid rgba(239, 68, 68, 0.35);
    color: var(--og-danger);
}

.status-locked.is-warning {
    background: rgba(245, 158, 11, 0.12);
    border-color: rgba(245, 158, 11, 0.35);
    color: var(--og-warning);
}
</style>

<form action="game.php?page=alienMoon" method="post">
    <div class="alien-moon-wrapper">
        
        <div class="alien-moon-header">
            {$LNG.alien_moon_title}
        </div>

        <div class="alien-moon-body">
            
            {if !empty($message)}
                <div class="alien-moon-alert" style="color: {$msgColor};">
                    {$message}
                </div>
            {/if}

            <div class="alien-moon-intro">
                <div>{$moon_intro|escape}</div>
                
                {if $chance_mode == 'global' || $enable_tf}
                <div class="alien-moon-stats">
                    {if $chance_mode == 'global'}
                        <div class="stat-badge">
                            <strong>{$LNG.alien_moon_chance}:</strong> {$global_chance}%
                        </div>
                    {/if}
                    {if $enable_tf}
                        <div class="stat-badge">
                            <strong>{$LNG.gl_debris_field}:</strong> {$tf_metall} {$LNG.tech[901]} / {$tf_kristall} {$LNG.tech[902]}
                        </div>
                    {/if}
                </div>
                {/if}
            </div>

            <div class="alien-moon-warning">
                &#9888; {$LNG.alien_moon_warning|escape}
            </div>

            <div class="alien-moon-grid">
                {foreach $packages as $id => $pkg}
                    <label class="moon-package-card">
                        <input type="radio" name="package_id" value="{$id}" {if $id == 1}checked{/if}>
                        <div class="moon-card-inner">
                            <div>
                                <div class="moon-pkg-title">{$pkg.name}</div>
                                <ul class="moon-pkg-details">
                                    <li>{$LNG.ov_diameter}: <span>{$pkg.size} km</span></li>
                                    {if $chance_mode == 'package'}
                                        <li>{$LNG.alien_moon_chance}: <span>{$pkg.chance}%</span></li>
                                    {/if}
                                </ul>
                            </div>
                            <div class="moon-pkg-cost">
                                {$pkg.cost} {$LNG.tech[921]}
                            </div>
                        </div>
                    </label>
                {/foreach}
            </div>

            <div class="alien-moon-footer">
                {if !$is_planet}
                    <div class="status-locked">{$LNG.alien_moon_planet_required}</div>
                {elseif $has_moon}
                    <div class="status-locked is-warning">{$LNG.alien_moon_already_has_moon}</div>
                {elseif $cooldown_remaining > 0}
                    <div class="status-locked">{$moon_cooldown_text|escape}</div>
                {else}
                    <input type="submit" name="buy_moon" class="alien-moon-btn" value="{$LNG.alien_moon_request|escape}">
                {/if}
            </div>

        </div>
    </div>
</form>

{/block}
