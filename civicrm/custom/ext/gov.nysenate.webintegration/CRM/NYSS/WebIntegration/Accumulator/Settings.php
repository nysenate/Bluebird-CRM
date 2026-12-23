<?php

class CRM_NYSS_WebIntegration_Accumulator_Settings
{
    public const SETTING_MAX_EVENT_ID = 'max_eventid';
    public const SETTING_LAST_UPDATE = 'last_update';

    // stores the settings. populated with load()
    protected $settings = [];
    public function __construct(
        protected PDO $db)
    {
    }

    /**
     * Loads max_eventid and last_update. Both rows must exist: the save
     * methods only UPDATE them, so a missing row would never be written and
     * every import would start over from event 0.
     *
     * @throws RuntimeException if either setting is missing
     */
    public function load() {
        $stmt = $this->db->prepare('SELECT option_name, option_value FROM settings where option_name IN(:1,:2)');
        $stmt->execute([':1' => self::SETTING_MAX_EVENT_ID, ':2' => self::SETTING_LAST_UPDATE]);
        $this->settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $stmt->closeCursor();

        // enforce the existence of max_eventid and last_update.
        if (!array_key_exists(self::SETTING_MAX_EVENT_ID, $this->settings)
            || !array_key_exists(self::SETTING_LAST_UPDATE, $this->settings)) {
            throw new RuntimeException('The local settings table must contain both '
                . self::SETTING_MAX_EVENT_ID . ' and ' . self::SETTING_LAST_UPDATE);
        }
        return $this->settings;
    }

    public function getSettings(): array
    {
        return $this->settings;
    }

    public function getMaxEventId(): int {
        return $this->settings[self::SETTING_MAX_EVENT_ID] ?? 0;
    }

    public function getLastUpdate(): ?string {
        return $this->settings[self::SETTING_LAST_UPDATE] ?? null;
    }

    public function touchLastUpdate() {
        // Use the database's clock (not PHP's), which may be in a different
        // time zone, and keep the value so the local copy matches what was saved.
        $now = $this->db->query('SELECT NOW()')->fetchColumn();
        $stmt = $this->db->prepare('UPDATE settings SET option_value = :value WHERE option_name = :name');
        $stmt->execute([':value' => $now, ':name' => self::SETTING_LAST_UPDATE]);
        $stmt->closeCursor();
        $this->settings[self::SETTING_LAST_UPDATE] = $now;
    }

    public function saveMaxEventId(int $max_event_id) {
        $stmt = $this->db->prepare('UPDATE settings SET option_value = :value WHERE option_name = :name');
        $stmt->execute([':value' => $max_event_id, ':name' => self::SETTING_MAX_EVENT_ID]);
        $stmt->closeCursor();
        $this->settings[self::SETTING_MAX_EVENT_ID] = $max_event_id;
    }

}