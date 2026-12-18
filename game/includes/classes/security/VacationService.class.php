<?php

declare(strict_types=1);

/** Commit player vacation status and the matching production state together. */
final class VacationService
{
    /** The caller must settle completed resource/queue updates before starting vacation. */
    public static function change(
        int $id,
        int $uni,
        bool $activate,
        #[SensitiveParameter] string $sid
    ): string {
        if ($id <= 0 || $uni <= 0 || $sid === '') {
            return 'denied';
        }

        return Database::get()->transaction(static function (Database $db) use ($id, $uni, $activate, $sid): array {
            $row = $db->selectSingle(
                'SELECT urlaubs_modus,urlaubs_until,b_tech,is_bot,is_alien_npc,bana
                 FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE',
                [':id' => $id, ':uni' => $uni]
            );
            if (!$row || (int) $row['is_bot'] !== 0 || (int) $row['is_alien_npc'] !== 0
                || (int) $row['bana'] !== 0) {
                return ['status' => 'denied'];
            }
            $now = time();
            $cutoff = $now - SESSION_LIFETIME;
            if (!$db->selectSingle(
                'SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid AND userID=:id
                 AND created>:created AND lastonline>:seen FOR UPDATE',
                [':sid' => $sid, ':id' => $id, ':created' => $cutoff, ':seen' => $cutoff]
            )) {
                return ['status' => 'denied'];
            }

            $active = (int) $row['urlaubs_modus'] === 1;
            if ($activate === $active) {
                return ['status' => 'unchanged'];
            }

            if ($activate) {
                // Check the database again; the preflight refresh is not authority to change state.
                if ((int) $row['b_tech'] !== 0
                    || $db->selectSingle(
                        'SELECT fleet_id FROM %%FLEETS%% WHERE fleet_owner=:id LIMIT 1 FOR UPDATE',
                        [':id' => $id]
                    )) {
                    return ['status' => 'busy'];
                }

                $planets = $db->select(
                    'SELECT id,b_building,b_hangar FROM %%PLANETS%%
                     WHERE id_owner=:id AND universe=:uni AND destruyed=0 FOR UPDATE',
                    [':id' => $id, ':uni' => $uni]
                );
                if (!$planets) {
                    return ['status' => 'denied'];
                }
                foreach ($planets as $planet) {
                    if ((int) $planet['b_building'] !== 0 || (int) $planet['b_hangar'] !== 0) {
                        return ['status' => 'busy'];
                    }
                }

                $config = $db->selectSingle(
                    'SELECT vmode_min_time FROM %%CONFIG%% WHERE uni=:uni',
                    [':uni' => $uni]
                );
                $minimum = $config ? (int) $config['vmode_min_time'] : -1;
                if ($minimum < 0 || $minimum > 2147483647 - $now) {
                    throw new RuntimeException('Invalid vacation duration.');
                }
                $until = $now + $minimum;

                if (!$db->update(
                    'UPDATE %%USERS%% SET urlaubs_modus=1,urlaubs_until=:until WHERE id=:id AND universe=:uni',
                    [':until' => $until, ':id' => $id, ':uni' => $uni]
                ) || $db->rowCount() !== 1) {
                    throw new RuntimeException('Vacation status update failed.');
                }
                if (!$db->update(
                    "UPDATE %%PLANETS%% SET last_update=:now,eco_hash='',
                        energy_used=0,energy=0,metal_mine_porcent='0',crystal_mine_porcent='0',
                        deuterium_sintetizer_porcent='0',solar_plant_porcent='0',fusion_plant_porcent='0',
                        solar_satelit_porcent='0',metal_perhour=0,crystal_perhour=0,deuterium_perhour=0
                     WHERE id_owner=:id AND universe=:uni",
                    [':now' => $now, ':id' => $id, ':uni' => $uni]
                )) {
                    throw new RuntimeException('Vacation production update failed.');
                }
                return ['status' => 'activated'];
            }

            if ((int) $row['urlaubs_until'] > $now) {
                return ['status' => 'too_early'];
            }

            if (!$db->update(
                'UPDATE %%USERS%% SET urlaubs_modus=0,urlaubs_until=0 WHERE id=:id AND universe=:uni',
                [':id' => $id, ':uni' => $uni]
            ) || $db->rowCount() !== 1) {
                throw new RuntimeException('Vacation status update failed.');
            }

            // Preserve the original game's 100% setting, but invalidate the production cache.
            // No vacation time can be counted as production when the next resource update runs.
            if (!$db->update(
                "UPDATE %%PLANETS%% SET last_update=:now,eco_hash='',
                    energy_used=10,energy=10,metal_mine_porcent='10',crystal_mine_porcent='10',
                    deuterium_sintetizer_porcent='10',solar_plant_porcent='10',fusion_plant_porcent='10',
                    solar_satelit_porcent='10'
                 WHERE id_owner=:id AND universe=:uni",
                [':now' => $now, ':id' => $id, ':uni' => $uni]
            )) {
                throw new RuntimeException('Vacation production restore failed.');
            }
            return ['status' => 'ended'];
        })['status'];
    }
}
