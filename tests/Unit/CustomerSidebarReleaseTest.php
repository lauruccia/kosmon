<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class CustomerSidebarReleaseTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('KM_CUSTOMER_SIDEBAR_LIBRARY_ONLY')) define('KM_CUSTOMER_SIDEBAR_LIBRARY_ONLY', true);
        require_once dirname(__DIR__, 2).'/aggiorna-sidebar-utenti.php';
    }

    public function test_patch_preserves_unrelated_changes_and_can_be_repeated(): void
    {
        $source = "modifica di un’altra chat\r\nprima\r\nfine\r\n";
        $hunks = [["prima\n", "prima\naggiunta sidebar\n"]];
        $expected = "modifica di un’altra chat\r\nprima\r\naggiunta sidebar\r\nfine\r\n";
        $this->assertSame($expected, km_customer_sidebar_patch($source, $hunks));
        $this->assertSame($expected, km_customer_sidebar_patch($expected, $hunks));
    }

    public function test_patch_refuses_conflicting_changes(): void
    {
        $this->expectException(RuntimeException::class);
        km_customer_sidebar_patch('blocco modificato da un’altra chat', [['blocco originale', 'blocco nuovo']]);
    }

    public function test_patch_refuses_ambiguous_blocks(): void
    {
        $this->expectException(RuntimeException::class);
        km_customer_sidebar_patch('prima prima', [['prima', 'dopo']]);
    }

    public function test_embedded_views_match_the_files_being_released(): void
    {
        $root = dirname(__DIR__, 2);
        $payload = km_customer_sidebar_payload();
        $this->assertCount(3, $payload);
        foreach ($payload as $path => $spec) {
            $current = (string) file_get_contents($root.'/'.$path);
            if ($spec['mode'] === 'patch') {
                $this->assertSame($current, km_customer_sidebar_patch($current, $spec['hunks']));
            } else {
                $this->assertSame(km_customer_sidebar_lf($current), $spec['content']);
            }
        }
    }

    public function test_server_layout_patch_preserves_changes_outside_its_blocks(): void
    {
        $relative = 'resources/views/layouts/portal.blade.php';
        $hunks = km_customer_sidebar_payload()[$relative]['hunks'];
        $current = km_customer_sidebar_lf((string) file_get_contents(dirname(__DIR__, 2).'/'.$relative));
        $old = $current;
        foreach (array_reverse($hunks) as [$before, $after]) $old = str_replace($after, $before, $old);
        $external = "{{-- Modifica indipendente dell’altra chat --}}\n";
        $this->assertSame($external.$current, km_customer_sidebar_patch($external.$old, $hunks));
    }

    public function test_restore_removes_only_new_release_files_and_restores_existing_files(): void
    {
        $root = sys_get_temp_dir().'/km-sidebar-test-'.bin2hex(random_bytes(6));
        mkdir($root);
        file_put_contents($root.'/layout.txt', 'layout aggiornato');
        file_put_contents($root.'/partial.txt', 'nuovo file');
        file_put_contents($root.'/altra-chat.txt', 'lavoro indipendente');
        try {
            km_customer_sidebar_restore($root, [
                'layout.txt'=>['before'=>'layout precedente', 'after'=>'layout aggiornato'],
                'partial.txt'=>['before'=>null, 'after'=>'nuovo file'],
            ]);
            $this->assertSame('layout precedente', file_get_contents($root.'/layout.txt'));
            $this->assertFileDoesNotExist($root.'/partial.txt');
            $this->assertSame('lavoro indipendente', file_get_contents($root.'/altra-chat.txt'));
        } finally {
            foreach (['layout.txt','partial.txt','altra-chat.txt'] as $name) if (is_file($root.'/'.$name)) unlink($root.'/'.$name);
            rmdir($root);
        }
    }

    public function test_restore_refuses_later_edits_before_touching_any_files(): void
    {
        $root = sys_get_temp_dir().'/km-sidebar-test-'.bin2hex(random_bytes(6));
        mkdir($root);
        file_put_contents($root.'/first.txt', 'versione nuova');
        file_put_contents($root.'/second.txt', 'modifica successiva');
        try {
            try {
                km_customer_sidebar_restore($root, [
                    'first.txt'=>['before'=>'versione vecchia', 'after'=>'versione nuova'],
                    'second.txt'=>['before'=>'vecchio', 'after'=>'nuovo'],
                ]);
                $this->fail('Il ripristino deve fermarsi su una modifica successiva.');
            } catch (RuntimeException) {
                $this->assertSame('versione nuova', file_get_contents($root.'/first.txt'));
                $this->assertSame('modifica successiva', file_get_contents($root.'/second.txt'));
            }
        } finally {
            unlink($root.'/first.txt'); unlink($root.'/second.txt'); rmdir($root);
        }
    }
}
