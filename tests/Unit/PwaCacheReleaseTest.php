<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class PwaCacheReleaseTest extends TestCase
{
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir().'/km-pwa-test-'.bin2hex(random_bytes(6));
        mkdir(self::$directory); mkdir(self::$directory.'/public_html'); mkdir(self::$directory.'/laravel-public');
        define('KM_PWA_LIBRARY_ONLY', true);
        define('KM_PWA_PUBLIC_ROOT', self::$directory.'/public_html');
        require_once dirname(__DIR__, 2).'/aggiorna-webapp-cache.php';
    }

    public static function tearDownAfterClass(): void
    {
        foreach (['public_html','laravel-public'] as $directory) {
            if (is_file(self::$directory.'/'.$directory.'/sw.js')) unlink(self::$directory.'/'.$directory.'/sw.js');
            rmdir(self::$directory.'/'.$directory);
        }
        rmdir(self::$directory);
    }

    private function previousWorker(): string
    {
        $source = km_pwa_lf((string) file_get_contents(dirname(__DIR__, 2).'/public/sw.js'));
        foreach (array_reverse(km_pwa_payload()['public/sw.js']['hunks']) as [$before, $after]) $source = str_replace($after, $before, $source);
        return str_replace("const CACHE_VERSION = 'kmoney-v6';", "const CACHE_VERSION = 'kmoney-v1';", $source);
    }

    public function test_upgrades_old_workers_without_changing_other_handlers(): void
    {
        $source = "// Modifica indipendente\n".$this->previousWorker();
        $result = km_pwa_upgrade_source($source);
        $this->assertStringStartsWith("// Modifica indipendente\n", $result);
        $this->assertStringContainsString("const CACHE_VERSION = 'kmoney-v6';", $result);
        $this->assertStringContainsString("fetch(request, { cache: 'no-store' })", $result);
        $this->assertStringNotContainsString('caches.open(PAGE_CACHE)', $result);
        foreach (['push','notificationclick','paymentrequest','message'] as $event) $this->assertSame(substr_count($source, "self.addEventListener('".$event."'"), substr_count($result, "self.addEventListener('".$event."'"));
        $this->assertSame($result, km_pwa_upgrade_source($result));
    }

    public function test_accepts_the_updated_worker_without_rewriting_it(): void
    {
        $current = (string) file_get_contents(dirname(__DIR__, 2).'/public/sw.js');
        $this->assertSame($current, km_pwa_upgrade_source($current));
    }

    public function test_refuses_an_unknown_newer_release(): void
    {
        $this->expectException(RuntimeException::class);
        km_pwa_upgrade_source(str_replace('kmoney-v1', 'kmoney-v99', $this->previousWorker()));
    }

    public function test_refuses_conflicting_fetch_changes(): void
    {
        $this->expectException(RuntimeException::class);
        km_pwa_upgrade_source(str_replace('cache.put(request, clone)', 'customCache.put(request, clone)', $this->previousWorker()));
    }

    public function test_targets_the_active_public_folder_and_preserves_a_later_edit(): void
    {
        file_put_contents(self::$directory.'/public_html/sw.js', $this->previousWorker());
        file_put_contents(self::$directory.'/laravel-public/sw.js', 'copia del repository da non toccare');
        $rows = km_pwa_plan(self::$directory);
        $this->assertTrue($rows['public/sw.js']['changed']);
        $this->assertSame(str_replace('\\','/',self::$directory.'/public_html/sw.js'), str_replace('\\','/',km_pwa_target(self::$directory,'public/sw.js')));
        $this->assertSame('copia del repository da non toccare', file_get_contents(self::$directory.'/laravel-public/sw.js'));
        file_put_contents(self::$directory.'/public_html/sw.js','modifica successiva');
        $this->expectException(RuntimeException::class);
        km_pwa_restore(self::$directory,$rows);
    }
}
