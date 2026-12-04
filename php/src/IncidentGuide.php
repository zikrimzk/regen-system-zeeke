<?php
declare(strict_types=1);

namespace ReGen;

use Throwable;

/**
 * Turns a Security monitor record into what happened, what to do and which buttons can help.
 * Diagnostics hold codes and code locations only: never SQL, exception messages, request data or personal details.
 */
final class IncidentGuide
{
    private const FIELDS = ['context', 'type', 'source', 'sqlState', 'databaseCode', 'transportCode', 'object', 'request'];

    private const MARKER = ' Technical: ';

    /** Kind => [title EN, title BM, meaning EN, meaning BM, steps EN, steps BM, buttons]. {object} is a table or column name. */
    private const GUIDES = [
        'db_schema' => ['The database is missing an upgrade', 'Pangkalan data belum dinaik taraf',
            'The code needs a table or column that this database does not have{object}. Pages that use it fail every time until the upgrade script is run.',
            'Kod memerlukan jadual atau lajur yang tiada dalam pangkalan data ini{object}. Halaman yang menggunakannya gagal setiap kali sehingga skrip naik taraf dijalankan.',
            ['Back up the database in your hosting panel.', 'In phpMyAdmin, import the missing files from database/migrations in number order (or database/combined-030-to-043.sql if none of 030 to 043 were run).', 'Press Check again. This record closes by itself when the database is complete.'],
            ['Buat sandaran pangkalan data dalam panel pengehosan.', 'Dalam phpMyAdmin, import fail yang belum dijalankan dari database/migrations mengikut turutan nombor (atau database/combined-030-to-043.sql jika 030 hingga 043 belum dijalankan).', 'Tekan Semak semula. Rekod ini ditutup sendiri apabila pangkalan data lengkap.'],
            ['check', 'health']],
        'db_connection' => ['The application could not reach the database', 'Aplikasi tidak dapat mencapai pangkalan data',
            'A request arrived while the database refused or dropped the connection.', 'Satu permintaan tiba ketika pangkalan data menolak atau memutuskan sambungan.',
            ['Press Check again. If the database answers now, it was a short outage.', 'If it keeps returning, check the database service and its connection limit in your hosting panel.', 'Confirm the database name, user and password in the server .env file.'],
            ['Tekan Semak semula. Jika pangkalan data menjawab sekarang, gangguan itu singkat.', 'Jika berulang, semak perkhidmatan pangkalan data dan had sambungannya dalam panel pengehosan.', 'Sahkan nama pangkalan data, pengguna dan kata laluan dalam fail .env pelayan.'],
            ['check', 'health']],
        'db_busy' => ['Two changes collided in the database', 'Dua perubahan bertembung dalam pangkalan data',
            'The database stopped one request because another was changing the same records. The user could simply try again.', 'Pangkalan data menghentikan satu permintaan kerana permintaan lain sedang mengubah rekod yang sama. Pengguna boleh cuba semula.',
            ['If it happened once or twice, mark it resolved.', 'If it repeats often, send the technical details to your developer.'],
            ['Jika berlaku sekali dua, tandakan selesai.', 'Jika kerap berulang, hantar butiran teknikal kepada pembangun anda.'], []],
        'database' => ['A database request failed', 'Satu permintaan pangkalan data gagal',
            'The database rejected something the application tried to read or save. This usually needs a code fix.', 'Pangkalan data menolak sesuatu yang cuba dibaca atau disimpan oleh aplikasi. Biasanya ia memerlukan pembetulan kod.',
            ['Open System health to rule out a missing upgrade.', 'Copy the technical details and send them to your developer.', 'Mark it resolved after the fix is uploaded.'],
            ['Buka Kesihatan sistem untuk memastikan tiada naik taraf tertinggal.', 'Salin butiran teknikal dan hantar kepada pembangun anda.', 'Tandakan selesai selepas pembetulan dimuat naik.'], ['health']],
        'network' => ['An outside service did not answer', 'Perkhidmatan luar tidak menjawab',
            'The application called another service (AI, Google sign-in, payments, email or live updates) and the call failed or timed out.', 'Aplikasi memanggil perkhidmatan lain (AI, log masuk Google, pembayaran, e-mel atau kemas kini langsung) dan panggilan itu gagal atau tamat masa.',
            ['Check the provider’s status page and your hosting outbound connection.', 'Check the related key or setting in this admin panel.', 'If it does not repeat, mark it resolved.'],
            ['Semak halaman status penyedia dan sambungan keluar pengehosan anda.', 'Semak kunci atau tetapan berkaitan dalam panel pentadbir ini.', 'Jika tidak berulang, tandakan selesai.'], ['health']],
        'code' => ['Part of the application failed', 'Sebahagian aplikasi gagal',
            'The application hit an error while handling a request. Admin settings cannot fix this; the code location below tells a developer where to look.', 'Aplikasi mengalami ralat semasa memproses permintaan. Tetapan pentadbir tidak dapat membaikinya; lokasi kod di bawah menunjukkan tempat pembangun perlu menyemak.',
            ['Copy the technical details and send them to your developer.', 'Mark it resolved after the fix is uploaded. A new record appears if it happens again.'],
            ['Salin butiran teknikal dan hantar kepada pembangun anda.', 'Tandakan selesai selepas pembetulan dimuat naik. Rekod baharu muncul jika ia berulang.'], ['health']],
        'unknown' => ['A request failed (older record)', 'Satu permintaan gagal (rekod lama)',
            'This record was saved before error details were kept, and its reference is not in the readable PHP error log.', 'Rekod ini disimpan sebelum butiran ralat disimpan, dan rujukannya tiada dalam log ralat PHP yang boleh dibaca.',
            ['Mark it resolved. If the problem still happens, the new record will show its cause here.', 'To trace this one, search your hosting PHP error log for the reference.'],
            ['Tandakan selesai. Jika masalah masih berlaku, rekod baharu akan menunjukkan puncanya di sini.', 'Untuk menjejaki rekod ini, cari rujukan tersebut dalam log ralat PHP pengehosan anda.'], []],
        'login' => ['Repeated sign-in failures', 'Kegagalan log masuk berulang',
            'One network entered a wrong password five or more times within 15 minutes. It may be a forgetful user or someone guessing passwords.', 'Satu rangkaian memasukkan kata laluan salah lima kali atau lebih dalam 15 minit. Mungkin pengguna terlupa atau seseorang meneka kata laluan.',
            ['If you do not recognise it, restrict the network for a few hours.', 'Press Check again to close the record once the attempts have stopped.'],
            ['Jika anda tidak mengenalinya, sekat rangkaian itu beberapa jam.', 'Tekan Semak semula untuk menutup rekod apabila percubaan sudah berhenti.'], ['restrict', 'check']],
        'mail' => ['Some emails were not delivered', 'Sebahagian e-mel tidak dihantar',
            'Notification emails are marked failed, or their delivery could not be confirmed.', 'E-mel pemberitahuan ditanda gagal, atau penghantarannya tidak dapat disahkan.',
            ['Check the mail server settings and send a test email.', 'Retry the failed emails. Unconfirmed ones are left alone so nobody receives a duplicate; review them in the delivery log.'],
            ['Semak tetapan pelayan mel dan hantar e-mel ujian.', 'Cuba semula e-mel yang gagal. E-mel yang belum disahkan tidak disentuh supaya tiada penerima mendapat salinan kedua; semaknya dalam log penghantaran.'],
            ['retryMail', 'deliverylog', 'email', 'check']],
        'worker' => ['Waiting messages are not being sent', 'Mesej menunggu tidak dihantar',
            'Messages have waited over 15 minutes, so the scheduled job that sends them is not running.', 'Mesej telah menunggu lebih 15 minit, jadi tugas berjadual yang menghantarnya tidak berjalan.',
            ['Press Send waiting messages to clear the queue now.', 'In your hosting panel, add a cron job that runs _app/jobs/process-notifications.php every minute so it does not come back.'],
            ['Tekan Hantar mesej menunggu untuk mengosongkan giliran sekarang.', 'Dalam panel pengehosan, tambah tugas cron yang menjalankan _app/jobs/process-notifications.php setiap minit supaya ia tidak berulang.'],
            ['sendMail', 'deliverylog', 'check']],
        'storage' => ['Server storage is nearly full', 'Storan pelayan hampir penuh',
            'Less than 512 MB is free. Saving files, previews and backups can start to fail.', 'Kurang daripada 512 MB tinggal. Penyimpanan fail, pratonton dan sandaran boleh mula gagal.',
            ['Remove old backups and logs in your hosting file manager, or raise the storage quota.', 'Press Check again.'],
            ['Buang sandaran dan log lama dalam pengurus fail pengehosan, atau tambah kuota storan.', 'Tekan Semak semula.'], ['recovery', 'health', 'check']],
        'audit' => ['Activity records need to be checked', 'Rekod aktiviti perlu disemak',
            'The database could not accept some activity records, so they were written to storage/audit/fallback.ndjson.', 'Pangkalan data tidak dapat menerima sebahagian rekod aktiviti, jadi ia ditulis ke storage/audit/fallback.ndjson.',
            ['Download and keep that file from your hosting file manager, then remove it from the server.', 'Press Check again.'],
            ['Muat turun dan simpan fail itu daripada pengurus fail pengehosan, kemudian buang daripada pelayan.', 'Tekan Semak semula.'], ['audit', 'check']],
        'live' => ['Live updates are delayed', 'Kemas kini langsung tertangguh',
            'The live-update provider could not be reached. Pages still refresh on a timer and delivery retries by itself.', 'Penyedia kemas kini langsung tidak dapat dicapai. Halaman masih dimuat semula mengikut masa dan penghantaran dicuba semula sendiri.',
            ['Press Test live updates. It sends a test message and says what is wrong.', 'A passing test closes this issue.'],
            ['Tekan Uji kemas kini langsung. Ia menghantar mesej ujian dan menyatakan masalahnya.', 'Ujian yang lulus menutup isu ini.'], ['testLive', 'health', 'check']],
    ];

    /** Codes that are safe to keep: where it failed and what class of failure, never the message. */
    public static function diagnostics(Throwable $error, string $context): array
    {
        $details = ['context' => $context, 'type' => $error::class, 'source' => basename($error->getFile()) . ':' . $error->getLine()];
        $cause = $error;
        while ($cause->getPrevious() !== null) $cause = $cause->getPrevious();
        if ($cause instanceof \PDOException) {
            $details['sqlState'] = (string) ($cause->errorInfo[0] ?? $cause->getCode());
            $details['databaseCode'] = (int) ($cause->errorInfo[1] ?? 0);
            // Only these two messages are read, and only for the schema name inside them.
            if (in_array($details['databaseCode'], [1054, 1146], true)
                && preg_match("/(?:Table|Unknown column) '([A-Za-z0-9_.]{1,100})'/", $cause->getMessage(), $match)) {
                $details['object'] = $details['databaseCode'] === 1146 ? preg_replace('/^[^.]+\./', '', $match[1]) : $match[1];
            }
        }
        if ($error instanceof \GuzzleHttp\Exception\ConnectException || $error instanceof \GuzzleHttp\Exception\RequestException) {
            $details['transportCode'] = (int) ($error->getHandlerContext()['errno'] ?? 0);
        }
        if (PHP_SAPI !== 'cli' && isset($_SERVER['REQUEST_URI'])) $details['request'] = Http::method() . ' ' . self::route(Http::path());
        return $details;
    }

    /** A path with record numbers, tokens and addresses replaced, so it names the feature and nothing else. */
    public static function route(string $path): string
    {
        $parts = array_map(static fn(string $part): string => match (true) {
            $part === '' => '',
            ctype_digit($part) => '{id}',
            strlen($part) > 24 || !preg_match('/^[a-z0-9._-]+$/D', $part) || preg_match('/\d{4,}/', $part) === 1 => '{value}',
            default => $part,
        }, explode('/', $path));
        return mb_substr(implode('/', $parts), 0, 120);
    }

    public static function record(array $diagnostics, string $reference): string
    {
        $pairs = [];
        foreach (self::FIELDS as $field) if (isset($diagnostics[$field])) $pairs[] = $field . '=' . str_replace(';', ',', (string) $diagnostics[$field]);
        return 'A request could not complete. Reference ' . $reference . '.' . self::MARKER . implode('; ', $pairs);
    }

    public static function title(array $diagnostics): string
    {
        return self::GUIDES[self::runtimeKind($diagnostics)][0];
    }

    /** The part of the incident key shared by every repeat of one problem (everything before the time bucket). */
    public static function signature(string $key): string
    {
        $cut = strrpos($key, ':');
        return $cut === false ? $key : substr($key, 0, $cut);
    }

    public static function kind(string $key, array $diagnostics = []): ?string
    {
        return match (strstr($key . ':', ':', true)) {
            'runtime' => self::runtimeKind($diagnostics),
            'login' => 'login', 'mail' => 'mail', 'worker' => 'worker', 'storage' => 'storage',
            'audit-fallback' => 'audit', 'managed-updates' => 'live',
            default => null,
        };
    }

    private static function runtimeKind(array $d): string
    {
        $code = (int) ($d['databaseCode'] ?? 0);
        return match (true) {
            in_array($code, [1054, 1146], true) => 'db_schema',
            in_array($code, [1040, 1044, 1045, 1049, 1203, 2002, 2006, 2013], true) => 'db_connection',
            in_array($code, [1205, 1213], true) => 'db_busy',
            isset($d['sqlState']) => 'database',
            isset($d['transportCode']) => 'network',
            isset($d['type']) => 'code',
            default => 'unknown',
        };
    }

    public static function reference(string $details): string
    {
        return preg_match('/Reference ([a-f0-9]{16})\./', $details, $match) ? $match[1] : '';
    }

    public static function parse(string $details): array
    {
        $at = strpos($details, self::MARKER);
        if ($at === false) return [];
        preg_match_all('/([A-Za-z]+)=([^;]*)/', substr($details, $at + strlen(self::MARKER)), $matches, PREG_SET_ORDER);
        $found = [];
        foreach ($matches as [, $name, $value]) if (in_array($name, self::FIELDS, true)) $found[$name] = trim($value);
        return $found;
    }

    /** Older records kept only a reference; the cause may still be in the PHP error log this application writes to. */
    public static function fromLog(array $references, ?string $file = null): array
    {
        $file ??= (string) ini_get('error_log');
        $wanted = array_flip(array_filter($references));
        if (!$wanted || $file === '' || !@is_file($file) || !@is_readable($file)) return [];
        $handle = @fopen($file, 'rb');
        if (!$handle) return [];
        $found = [];
        try {
            // shortcut: only the newest 4 MB are searched; a busier server needs the record's own details, which new records carry.
            $size = (int) (fstat($handle)['size'] ?? 0);
            if ($size > 4194304) fseek($handle, $size - 4194304);
            while (($line = fgets($handle, 8192)) !== false) {
                $at = strpos($line, '[ReGen PHP Error] ');
                if ($at === false) continue;
                $entry = json_decode(trim(substr($line, $at + 18)), true);
                $id = is_array($entry) ? (string) ($entry['requestId'] ?? '') : '';
                if (isset($wanted[$id])) $found[$id] = array_map('strval', array_intersect_key($entry, array_flip(self::FIELDS)));
            }
        } finally {
            fclose($handle);
        }
        return $found;
    }

    /** @return array{kind:string,title:string,meaning:string,steps:string[],actions:string[],facts:array<string,string>}|null */
    public static function describe(string $key, string $details, array $diagnostics, bool $malay): ?array
    {
        $kind = self::kind($key, $diagnostics);
        if ($kind === null) return null;
        [$title, $titleMs, $meaning, $meaningMs, $steps, $stepsMs, $actions] = self::GUIDES[$kind];
        $object = (string) ($diagnostics['object'] ?? '');
        $meaning = str_replace('{object}', $object === '' ? '' : ' (' . $object . ')', $malay ? $meaningMs : $meaning);
        // Detection records start with a live count that the general explanation lacks.
        if (in_array($kind, ['login', 'mail'], true) && preg_match('/^(\d+) /', $details, $count)) {
            $label = $kind === 'mail' ? ($malay ? 'E-mel terjejas' : 'Emails affected') : ($malay ? 'Log masuk gagal dalam 15 minit' : 'Failed sign-ins in 15 minutes');
            $meaning = $label . ': ' . $count[1] . '. ' . $meaning;
        }
        $facts = $diagnostics;
        $reference = self::reference($details);
        if ($reference !== '') $facts['reference'] = $reference;
        return ['kind' => $kind, 'title' => $malay ? $titleMs : $title, 'meaning' => $meaning, 'steps' => $malay ? $stepsMs : $steps,
            'actions' => $actions, 'facts' => array_map('strval', $facts)];
    }
}
