<?php
/**
 * Dev only: make a test watermark PNG and a test "game photo" (6000×4000 with a labelled grid, so crops
 * are easy to check). Writes to wp-content/prexies-dev/out/. Uses GD (the wp-env CLI image's Imagick
 * has no format delegates).
 *
 *   npm run wp -- eval-file wp-content/prexies-dev/wm-test-assets.php
 */
ini_set( 'memory_limit', '1024M' ); // phpcs:ignore WordPress.PHP.IniSet -- dev script, one big GD image
$out  = __DIR__ . '/out';
$font = '/usr/local/lib/php/test/imagick/tests/anonymous_pro_minus.ttf'; // ships with the wp-env image
wp_mkdir_p( $out );

// Watermark: white "PREXIES" with a dark outline on transparent.
$m = imagecreatetruecolor( 1200, 300 );
imagealphablending( $m, false );
imagesavealpha( $m, true );
imagefill( $m, 0, 0, imagecolorallocatealpha( $m, 0, 0, 0, 127 ) );
imagealphablending( $m, true );
$white = imagecolorallocate( $m, 255, 255, 255 );
$dark  = imagecolorallocatealpha( $m, 0, 0, 0, 60 );
foreach ( [ [ -4, 0 ], [ 4, 0 ], [ 0, -4 ], [ 0, 4 ] ] as [ $dx, $dy ] ) {
	imagettftext( $m, 150, 0, 70 + $dx, 210 + $dy, $dark, $font, 'PREXIES' );
}
imagettftext( $m, 150, 0, 70, 210, $white, $font, 'PREXIES' );
imagepng( $m, "$out/test-watermark.png" );

// Photo: blue → red gradient, 1000 px grid, cells labelled A1…D6.
$w   = 6000;
$h   = 4000;
$img = imagecreatetruecolor( $w, $h );
for ( $x = 0; $x < $w; $x += 4 ) {
	$t = $x / $w;
	imagefilledrectangle( $img, $x, 0, $x + 3, $h, imagecolorallocate( $img, (int) ( 29 + 171 * $t ), (int) ( 59 - 43 * $t ), (int) ( 110 - 64 * $t ) ) );
}
$line = imagecolorallocate( $img, 230, 230, 230 );
imagesetthickness( $img, 6 );
for ( $x = 0; $x <= $w; $x += 1000 ) {
	imageline( $img, $x, 0, $x, $h, $line );
}
for ( $y = 0; $y <= $h; $y += 1000 ) {
	imageline( $img, 0, $y, $w, $y, $line );
}
$label = imagecolorallocate( $img, 255, 255, 255 );
for ( $r = 0; $r < 4; $r++ ) {
	for ( $c = 0; $c < 6; $c++ ) {
		imagettftext( $img, 160, 0, $c * 1000 + 300, $r * 1000 + 590, $label, $font, chr( 65 + $r ) . ( $c + 1 ) );
	}
}
imagejpeg( $img, "$out/Test Game_LP_9001.jpg", 85 );
WP_CLI::success( "Wrote $out/test-watermark.png and $out/Test Game_LP_9001.jpg" );
