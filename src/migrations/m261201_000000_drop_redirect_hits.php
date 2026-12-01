<?php

namespace rondodevs\toolkit\migrations;

use craft\db\Migration;

/**
 * Drops the redirects' visit counters (`hits`, `lastHit`): nothing counts visits any more. The table
 * is a SettingsTable, created on first use, so it may not exist yet.
 */
class m261201_000000_drop_redirect_hits extends Migration
{
    private const TABLE = '{{%toolkit_redirects}}';

    public function safeUp(): bool
    {
        if (!$this->db->tableExists(self::TABLE)) {
            return true;
        }

        foreach (['hits', 'lastHit'] as $column) {
            if ($this->db->columnExists(self::TABLE, $column)) {
                $this->dropColumn(self::TABLE, $column);
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261201_000000_drop_redirect_hits cannot be reverted.\n";

        return false;
    }
}
