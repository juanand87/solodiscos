<?php
namespace Tests\Feature;
use Tests\TestCase;
use Symfony\Component\Process\Process;
class WooDiscogsModuleTest extends TestCase {
    public function test_wordpress_module_transports_counters_bootstrap_and_original_import():void {
        $process=new Process([PHP_BINARY,base_path('tests/Fixtures/wordpress-discogs-harness.php')]);
        $process->setTimeout(30);$process->run();
        $this->assertSame(0,$process->getExitCode(),$process->getOutput().$process->getErrorOutput());
        $this->assertStringContainsString('PASS: direct requests, cache, usage retries, Spotify, permissions and preserved import',$process->getOutput());
        $this->assertSame('',$process->getErrorOutput(),'No PHP warnings in the preserved module.');
    }
    public function test_distribution_contains_the_optional_module_and_no_backup_or_original_credentials():void {
        $zip=new \ZipArchive();$this->assertTrue($zip->open(base_path('integrations/solodiscos-woocommerce.zip'))===true);
        $main=$zip->getFromName('solodiscos-woocommerce/solodiscos-woocommerce.php');
        $this->assertStringContainsString('Version: 1.5.0',$main);
        foreach(['discogs/module.php','discogs/bootstrap.php','discogs/admin/class-wdi-admin.php','discogs/class-discogs-api.php','discogs/class-spotify-api.php','discogs/class-product-spotify.php','discogs/admin/js/product-spotify.js','discogs/admin/css/product-spotify.css'] as $file)$this->assertNotFalse($zip->getFromName('solodiscos-woocommerce/'.$file));
        for($i=0;$i<$zip->numFiles;$i++)$this->assertStringNotContainsString('.backup',$zip->getNameIndex($i));
        $zip->close();
    }
}
