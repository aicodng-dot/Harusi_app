<?php

namespace Tests\Feature\Workflow02;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * WorkspaceProvisioner requires a real commit boundary (no open transaction), which
 * RefreshDatabase's wrapping transaction cannot give. Like CustomerWorkspaceCreationTest,
 * copy the migrated schema and rows into a separate in-memory connection and make it
 * the default for the rest of the test.
 */
trait UsesCommitConnection
{
    private ?string $originalConnection = null;

    private ?string $commitConnection = null;

    protected function useCommitConnection(): Connection
    {
        $source = DB::connection();
        $this->originalConnection = DB::getDefaultConnection();
        $name = 'workflow02_commit';
        config(['database.connections.'.$name => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        $db = DB::connection($name);
        $this->commitConnection = $name;
        $objects = $source->selectFromWriteConnection("SELECT type, name, sql FROM sqlite_master WHERE type IN ('table','index') AND name NOT LIKE 'sqlite_%' AND sql IS NOT NULL ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END, name");
        foreach ($objects as $object) {
            $db->statement($object->sql);
        }
        foreach ($objects as $object) {
            if ($object->type === 'table') {
                foreach ($source->table($object->name)->useWritePdo()->get() as $row) {
                    $db->table($object->name)->insert((array) $row);
                }
            }
        }
        $db->getSchemaBuilder()->enableForeignKeyConstraints();
        DB::setDefaultConnection($name);

        return $db;
    }

    protected function restoreConnection(): void
    {
        if ($this->originalConnection !== null) {
            DB::setDefaultConnection($this->originalConnection);
            $this->originalConnection = null;
        }
        if ($this->commitConnection !== null) {
            DB::purge($this->commitConnection);
            $this->commitConnection = null;
        }
    }
}
