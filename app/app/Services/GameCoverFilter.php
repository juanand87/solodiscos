<?php

namespace App\Services;

class GameCoverFilter
{
    public function accepts(\GdImage $image, int $width, int $height): bool
    {
        // The stored thumbnail is square even when the product photograph was wide.
        if (min($width,$height) < max($width,$height)*0.94) return false;

        $sample = imagecreatetruecolor(48,48);
        imagealphablending($sample,false);
        imagecopyresampled($sample,$image,0,0,0,0,48,48,imagesx($image),imagesy($image));

        // A jacket with a protruding record usually sits on a flat or transparent
        // background. Check for broad empty margins on the outside of the artwork.
        $corners = [imagecolorat($sample,1,1),imagecolorat($sample,46,1),
            imagecolorat($sample,1,46),imagecolorat($sample,46,46)];
        // The sleeve may fill the height while only the two corners beside the disc are empty.
        foreach ([[0,1],[2,3],[0,2],[1,3]] as $side=>[$start,$end]) {
            if (!$this->similar($corners[$start],$corners[$end])) continue;
            $edge = fn (int $i) => match ($side) {
                0 => imagecolorat($sample,$i,3),
                1 => imagecolorat($sample,$i,44),
                2 => imagecolorat($sample,3,$i),
                3 => imagecolorat($sample,44,$i),
            };
            $isEmpty = fn (int $i) => $this->similar($corners[$start],$edge($i));
            if ($isEmpty(5) && $isEmpty(42) && !$isEmpty(20) && !$isEmpty(24) && !$isEmpty(28)) return false;
        }
        $background = null;
        foreach ($corners as $color) {
            if (count(array_filter($corners,fn ($other) => $this->similar($color,$other))) >= 3) {
                $background = $color;
                break;
            }
        }
        if ($background === null) return true;

        $empty = [0,0,0,0];
        for ($i=0;$i<48;$i++) {
            for ($j=0;$j<3;$j++) {
                foreach ([[$i,$j],[$i,47-$j],[$j,$i],[47-$j,$i]] as $side=>[$x,$y]) {
                    if ($this->similar($background,imagecolorat($sample,$x,$y))) $empty[$side]++;
                }
            }
        }

        return count(array_filter($empty,fn ($pixels) => $pixels >= 133)) < 2;
    }

    private function similar(int $a, int $b): bool
    {
        if (($a >> 24) > 90 || ($b >> 24) > 90) return ($a >> 24) > 90 && ($b >> 24) > 90;

        return abs((($a >> 16)&255)-(($b >> 16)&255)) <= 13
            && abs((($a >> 8)&255)-(($b >> 8)&255)) <= 13
            && abs(($a&255)-($b&255)) <= 13;
    }
}
