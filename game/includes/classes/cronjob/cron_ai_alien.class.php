<?php
/**
 * SteamNova: Alien counterattack queue cron adapter (Phase 3E).
 * Simulation only. No fleet launching or ship spawning.
 */
declare(strict_types=1);

class cron_ai_alien
{
    public function run(): void
    {
        require_once ROOT_PATH . 'includes/classes/alien/AlienCounterAttackCronjob.php';
        (new AlienCounterAttackCronjob())->run();
    }
}