<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GatewayIndexPreflight
{
    /**
     * Inspect nullable unique columns for empty strings or duplicate non-null values before indexing.
     * Never mutates data; aborts with an actionable report so operators can remediate safely.
     *
     * @param  array<string, string>  $columnToIndexMap  Map of [column_name => index_name]
     */
    public static function assertNoDuplicatesOrEmptyStrings(string $table, array $columnToIndexMap): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        $issues = [];

        foreach ($columnToIndexMap as $column => $indexName) {
            if (!Schema::hasColumn($table, $column) || Schema::hasIndex($table, $indexName)) {
                continue;
            }

            $emptyIds = DB::table($table)
                ->where($column, '')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            if (!empty($emptyIds)) {
                $idList = implode(', ', $emptyIds);
                $issues[] = "- {$table}.{$column} has empty-string ('') values in row IDs: [{$idList}]. "
                    . "Manual fix: review rows and run `UPDATE {$table} SET {$column} = NULL WHERE {$column} = '';`";
            }

            $duplicateValues = DB::table($table)
                ->select($column)
                ->whereNotNull($column)
                ->where($column, '!=', '')
                ->groupBy($column)
                ->havingRaw('COUNT(*) > 1')
                ->pluck($column)
                ->all();

            foreach ($duplicateValues as $dupValue) {
                $rowIds = DB::table($table)
                    ->where($column, $dupValue)
                    ->orderBy('id')
                    ->pluck('id')
                    ->all();
                $idList = implode(', ', $rowIds);
                $issues[] = "- {$table}.{$column} has duplicate value '{$dupValue}' across row IDs: [{$idList}]. "
                    . "Manual fix: inspect rows `SELECT * FROM {$table} WHERE id IN ({$idList});` and resolve duplicates before migrating.";
            }
        }

        if (!empty($issues)) {
            throw new \RuntimeException(
                "Migration aborted safely by GatewayIndexPreflight on table '{$table}' to protect payment records.\n"
                . "No records were deleted or modified. Resolve the following issues manually and re-run `php artisan migrate`:\n"
                . implode("\n", $issues)
            );
        }
    }
}
