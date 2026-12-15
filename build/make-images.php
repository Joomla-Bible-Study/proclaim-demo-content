#!/usr/bin/env php
<?php

/**
 * Draws the demo content's images into content/images/.
 *
 * Every image here is drawn from shapes by this script: original artwork,
 * no photographs and no fonts. The teachers are fictional, so their pictures
 * are illustrated figures, never photos of a real person.
 *
 * Usage:
 *   php build/make-images.php
 *
 * Drawn at four times the size and scaled down, which smooths the edges GD
 * leaves jagged. GD writes the same bytes for the same drawing, so running
 * it again changes nothing in git.
 *
 * @package    ProclaimDemoContent
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

declare(strict_types=1);

const OUT   = __DIR__ . '/../content/images';
const SCALE = 4;

/**
 * A colour from a hex string, on the given image.
 */
function colour(GdImage $img, string $hex): int
{
    return imagecolorallocate($img, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
}

/**
 * Fill top to bottom with a gradient between two colours.
 */
function gradient(GdImage $img, string $top, string $bottom): void
{
    $h = imagesy($img);
    $w = imagesx($img);
    $a = [hexdec(substr($top, 1, 2)), hexdec(substr($top, 3, 2)), hexdec(substr($top, 5, 2))];
    $b = [hexdec(substr($bottom, 1, 2)), hexdec(substr($bottom, 3, 2)), hexdec(substr($bottom, 5, 2))];

    for ($y = 0; $y < $h; $y++) {
        $t = $y / max(1, $h - 1);
        $c = imagecolorallocate(
            $img,
            (int) round($a[0] + ($b[0] - $a[0]) * $t),
            (int) round($a[1] + ($b[1] - $a[1]) * $t),
            (int) round($a[2] + ($b[2] - $a[2]) * $t)
        );
        imageline($img, 0, $y, $w - 1, $y, $c);
    }
}

/**
 * Scale a drawing down to its final size and write it as PNG.
 */
function save(GdImage $big, string $name): void
{
    $w   = intdiv(imagesx($big), SCALE);
    $h   = intdiv(imagesy($big), SCALE);
    $out = imagecreatetruecolor($w, $h);

    imagecopyresampled($out, $big, 0, 0, 0, 0, $w, $h, imagesx($big), imagesy($big));
    imagepng($out, OUT . '/' . $name, 9);
    echo $name, ' ', $w, 'x', $h, ' ', filesize(OUT . '/' . $name), " bytes\n";
}

/**
 * A teacher's picture: a figure, head and shoulders, on a coloured disc.
 *
 * @param   array{bg: string, disc: string, body: string, skin: string, hair: string}  $c     Colours
 * @param   string                                                                    $hair  short, long or none
 */
function avatar(string $name, array $c, string $hair): void
{
    $s   = 600 * SCALE;
    $img = imagecreatetruecolor($s, $s);

    imagefill($img, 0, 0, colour($img, $c['bg']));
    imagefilledellipse($img, $s / 2, $s / 2, (int) ($s * 0.86), (int) ($s * 0.86), colour($img, $c['disc']));

    // Shoulders, cut off by the bottom edge
    imagefilledellipse($img, $s / 2, (int) ($s * 0.98), (int) ($s * 0.78), (int) ($s * 0.62), colour($img, $c['body']));
    // Neck
    imagefilledrectangle($img, (int) ($s * 0.455), (int) ($s * 0.52), (int) ($s * 0.545), (int) ($s * 0.70), colour($img, $c['skin']));

    if ($hair === 'long') {
        imagefilledellipse($img, $s / 2, (int) ($s * 0.44), (int) ($s * 0.40), (int) ($s * 0.46), colour($img, $c['hair']));
        imagefilledrectangle($img, (int) ($s * 0.30), (int) ($s * 0.44), (int) ($s * 0.70), (int) ($s * 0.62), colour($img, $c['hair']));
    }

    // Head
    imagefilledellipse($img, $s / 2, (int) ($s * 0.40), (int) ($s * 0.30), (int) ($s * 0.36), colour($img, $c['skin']));

    if ($hair === 'short' || $hair === 'long') {
        imagefilledarc($img, $s / 2, (int) ($s * 0.37), (int) ($s * 0.32), (int) ($s * 0.34), 180, 360, colour($img, $c['hair']), IMG_ARC_PIE);
    }

    save($img, $name);
}

/**
 * A leaf: a pointed oval from its base to its tip, as a polygon.
 *
 * @param   float  $width  How wide it is at the middle, as a share of its length
 *
 * @return  list<int>  Polygon points
 */
function leaf(float $bx, float $by, float $tx, float $ty, float $width): array
{
    $dx = $tx - $bx;
    $dy = $ty - $by;
    $nx = -$dy * $width;
    $ny = $dx * $width;
    $points = [];

    foreach ([1, -1] as $side) {
        for ($i = 0; $i <= 24; $i++) {
            $t = $side === 1 ? $i / 24 : 1 - $i / 24;
            $bulge = sin($t * M_PI) * $side;
            $points[] = (int) round($bx + $dx * $t + $nx * $bulge);
            $points[] = (int) round($by + $dy * $t + $ny * $bulge);
        }
    }

    return $points;
}

/**
 * "Growing in Faith": a seedling rising from the soil into morning light.
 */
function growingInFaith(): void
{
    $w   = 1200 * SCALE;
    $h   = 675 * SCALE;
    $img = imagecreatetruecolor($w, $h);

    gradient($img, '#cfe8f3', '#f6f1dc');

    imagefilledellipse($img, (int) ($w * 0.78), (int) ($h * 0.26), (int) ($h * 0.30), (int) ($h * 0.30), colour($img, '#f7d774'));

    // The stem, a gentle curve; $at() gives its point at a share of its height
    $at = static fn (float $t): array => [$w * 0.5 + sin($t * 3.0) * $w * 0.03, $h * (0.86 - $t * 0.48)];

    $green = colour($img, '#3f8f4f');
    $leafA = colour($img, '#5cb26a');
    $leafB = colour($img, '#4ea35d');

    [$x1, $y1] = $at(0.45);
    [$x2, $y2] = $at(0.70);
    [$x3, $y3] = $at(1.0);

    imagefilledpolygon($img, leaf($x1, $y1, $x1 - $w * 0.17, $y1 - $h * 0.13, 0.28), $leafB);
    imagefilledpolygon($img, leaf($x2, $y2, $x2 + $w * 0.17, $y2 - $h * 0.15, 0.28), $leafA);
    imagefilledpolygon($img, leaf($x3, $y3, $x3 + $w * 0.02, $y3 - $h * 0.12, 0.30), $leafA);

    imagesetthickness($img, 12 * SCALE);

    for ($i = 0; $i < 48; $i++) {
        [$ax, $ay] = $at($i / 48);
        [$bx, $by] = $at(($i + 1) / 48);
        imageline($img, (int) $ax, (int) $ay, (int) $bx, (int) $by, $green);
    }

    // Soil, drawn last so the stem rises out of it
    imagefilledellipse($img, $w / 2, (int) ($h * 1.30), (int) ($w * 1.6), (int) ($h * 1.0), colour($img, '#7a5a3a'));

    save($img, 'series-growing-in-faith.png');
}

/**
 * "Psalms for Ordinary Days": the sun coming up over layered hills.
 */
function psalmsForOrdinaryDays(): void
{
    $w   = 1200 * SCALE;
    $h   = 675 * SCALE;
    $img = imagecreatetruecolor($w, $h);

    gradient($img, '#2f3e6b', '#f2a96b');

    imagefilledellipse($img, (int) ($w * 0.40), (int) ($h * 0.70), (int) ($h * 0.44), (int) ($h * 0.44), colour($img, '#fbe3a1'));

    $layers = [
        ['#7d5a7a', 0.62, 0.06, 2.1, 0.4],
        ['#5b4566', 0.72, 0.05, 3.3, 1.7],
        ['#3b2f4d', 0.83, 0.04, 4.6, 0.9],
    ];

    foreach ($layers as [$hex, $base, $amp, $freq, $phase]) {
        $points = [0, $h];

        for ($x = 0; $x <= 60; $x++) {
            $points[] = (int) ($w * $x / 60);
            $points[] = (int) ($h * ($base + sin($x / 60 * $freq * M_PI + $phase) * $amp));
        }

        $points[] = $w;
        $points[] = $h;
        imagefilledpolygon($img, $points, colour($img, $hex));
    }

    save($img, 'series-psalms-for-ordinary-days.png');
}

if (!is_dir(OUT)) {
    mkdir(OUT, 0755, true);
}

avatar('teacher-rebecca-lawson.png', ['bg' => '#e8eef6', 'disc' => '#b9cde4', 'body' => '#2e5c8a', 'skin' => '#e9c4a6', 'hair' => '#6b3f2a'], 'long');
avatar('teacher-marcus-chen.png', ['bg' => '#eef3ea', 'disc' => '#c7dcb9', 'body' => '#3d6b45', 'skin' => '#e3b98f', 'hair' => '#1f1f24'], 'short');
avatar('teacher-sam-whitfield.png', ['bg' => '#f6eee6', 'disc' => '#ecc9a8', 'body' => '#9a4f2d', 'skin' => '#c68f68', 'hair' => '#3a2a20'], 'short');
growingInFaith();
psalmsForOrdinaryDays();
