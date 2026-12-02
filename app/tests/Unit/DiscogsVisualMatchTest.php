<?php
namespace Tests\Unit;
use Tests\TestCase;
use App\Services\{DiscogsVisualMatch,PerceptualHash};
use Tests\Support\CoverImageFixtures;

class DiscogsVisualMatchTest extends TestCase {
    use CoverImageFixtures;
    private function descriptor(string $bytes):array {
        $data=app(PerceptualHash::class)->fromBytes($bytes);
        try{return ['hash'=>$data['phash'],'colors'=>app(DiscogsVisualMatch::class)->colors($data['image'])];}finally{imagedestroy($data['image']);}
    }
    public function test_identical_and_resized_recompressed_fixtures_have_high_resemblance():void {
        $a=$this->descriptor($this->coverBytes());$same=$this->descriptor($this->coverBytes());$resized=$this->descriptor($this->coverBytes(false,256,true));
        $matcher=app(DiscogsVisualMatch::class);
        $this->assertSame('high',$matcher->compare($a,$same)['level']);$this->assertSame('high',$matcher->compare($a,$resized)['level']);
        $this->assertNotSame('high',$matcher->compare($a,$this->descriptor($this->coverBytes(true)))['level']);
    }
    public function test_same_grayscale_structure_with_different_colors_is_not_a_match():void {
        $descriptors=[];
        foreach([true,false] as $red){$image=imagecreatetruecolor(128,128);
            for($y=0;$y<128;$y++)for($x=0;$x<128;$x++){$v=30+(($x*3+$y*2+($x*$y)%71)%220);imagesetpixel($image,$x,$y,$red?$v<<16:$v<<8);}
            ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);$descriptors[]=$this->descriptor($bytes);
        }
        $match=app(DiscogsVisualMatch::class)->compare(...$descriptors);
        $this->assertLessThanOrEqual(8,$match['distance']);$this->assertSame('none',$match['level']);
    }
    public function test_old_forty_percent_distance_is_no_visual_match_not_a_percentage():void {
        $a=['hash'=>str_repeat('0',16),'colors'=>array_fill(0,64,1/64)];$b=$a;$b['hash']=str_repeat('f',9).'c'.str_repeat('0',6);
        $match=app(DiscogsVisualMatch::class)->compare($a,$b);
        $this->assertSame(38,$match['distance']);$this->assertSame('none',$match['level']);$this->assertSame('Sin coincidencia visual',$match['label']);$this->assertArrayNotHasKey('similarity',$match);
        $this->assertStringNotContainsString('%',$match['label']);
    }
}
