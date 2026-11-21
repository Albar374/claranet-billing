<?php

namespace App\Http\Controllers;

use App\Services\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function __construct(private CompanyContext $companyContext) {}

    public function index()
    {
        $user = auth()->user();

        // Tentukan perusahaan apa saja yang boleh di-backup oleh user ini.
        //   - Developer / shared staff (company_id null) → A + B
        //   - Admin company A → hanya A
        //   - Admin company B → hanya B
        $companies = [];

        $isDeveloper = $user?->hasRole(\App\Models\User::DEVELOPER_ROLE) ?? false;
        $userCid     = $user?->company_id;

        foreach (CompanyContext::COMPANIES as $cid => $meta) {
            $isAllowed = $isDeveloper
                || $userCid === null
                || $userCid === $cid;

            if (!$isAllowed) continue;

            $conn   = $meta['connection'];
            $dbName = config("database.connections.{$conn}.database");
            $host   = config("database.connections.{$conn}.host");
            $port   = config("database.connections.{$conn}.port");

            // Cek koneksi & hitung tabel
            $reachable = true;
            $tableCount = null;
            try {
                $tableCount = count(DB::connection($conn)->select('SHOW TABLES'));
            } catch (\Throwable $e) {
                $reachable = false;
            }

            $companies[] = [
                'id'         => $cid,
                'key'        => $cid === CompanyContext::COMPANY_A ? 'a' : 'b',
                'name'       => CompanyContext::nameFor($cid),
                'connection' => $conn,
                'database'   => $dbName,
                'host'       => $host,
                'port'       => $port,
                'reachable'  => $reachable,
                'tables'     => $tableCount,
            ];
        }

        return view('backup.index', compact('companies'));
    }

    public function download(Request $request): StreamedResponse
    {
        $user = auth()->user();

        // Parameter ?company=a|b — default a
        $companyKey = strtolower((string) $request->query('company', 'a'));
        $cid        = $companyKey === 'b' ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;

        $isDeveloper = $user?->hasRole(\App\Models\User::DEVELOPER_ROLE) ?? false;
        $userCid     = $user?->company_id;

        if (!$isDeveloper && $userCid !== null && $userCid !== $cid) {
            abort(403, 'Anda tidak diizinkan mengunduh backup perusahaan ini.');
        }

        $conn   = CompanyContext::connectionFor($cid);
        $label  = CompanyContext::nameFor($cid);
        $dbName = config("database.connections.{$conn}.database");
        $host   = config("database.connections.{$conn}.host");

        $filename = 'backup_' . $dbName . '_' . now()->format('Ymd_His') . '.sql';

        return response()->streamDownload(function () use ($conn, $dbName, $host, $label) {
            $db = DB::connection($conn);

            echo "-- ISP Billing System — Database Backup\n";
            echo "-- Perusahaan : {$label}\n";
            echo "-- Koneksi    : {$conn}\n";
            echo "-- Generated  : " . now()->format('Y-m-d H:i:s') . "\n";
            echo "-- Database   : {$dbName}\n";
            echo "-- Host       : {$host}\n";
            echo "\n";
            echo "SET FOREIGN_KEY_CHECKS=0;\n";
            echo "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n";
            echo "SET NAMES utf8mb4;\n\n";

            $tables = $db->select('SHOW TABLES');
            foreach ($tables as $tableRow) {
                $table = array_values((array) $tableRow)[0];

                echo "-- --------------------------------------------------------\n";
                echo "-- Table: `{$table}`\n";
                echo "-- --------------------------------------------------------\n\n";

                // DROP + CREATE
                $createRow = $db->select("SHOW CREATE TABLE `{$table}`");
                $createSql = array_values((array) $createRow[0])[1];
                echo "DROP TABLE IF EXISTS `{$table}`;\n";
                echo $createSql . ";\n\n";

                // Data
                $rows = $db->table($table)->get();
                if ($rows->isEmpty()) {
                    continue;
                }

                $columns = array_keys((array) $rows->first());
                $colList = '`' . implode('`, `', $columns) . '`';

                $chunkSize = 100;
                $chunk     = [];

                foreach ($rows as $row) {
                    $values = [];
                    foreach ((array) $row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } elseif (is_numeric($value)) {
                            $values[] = $value;
                        } else {
                            $values[] = "'" . addslashes($value) . "'";
                        }
                    }
                    $chunk[] = '(' . implode(', ', $values) . ')';

                    if (count($chunk) >= $chunkSize) {
                        echo "INSERT INTO `{$table}` ({$colList}) VALUES\n"
                            . implode(",\n", $chunk) . ";\n";
                        $chunk = [];
                    }
                }

                if (!empty($chunk)) {
                    echo "INSERT INTO `{$table}` ({$colList}) VALUES\n"
                        . implode(",\n", $chunk) . ";\n";
                }

                echo "\n";
            }

            echo "SET FOREIGN_KEY_CHECKS=1;\n";
        }, $filename, [
            'Content-Type'        => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
