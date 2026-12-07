<?php
/**
 * Dev only: generate test JPEGs that look like a Lightroom "Prexies Web" export.
 * Run: npm run wp -- eval-file wp-content/prexies-dev/make-fixtures.php
 * Writes to wp-content/prexies-dev/fixtures/ (mapped to scripts/wp/fixtures, git-ignored).
 */
ini_set( 'memory_limit', '768M' );
$dir = __DIR__ . '/fixtures';
if ( ! is_dir( $dir ) ) { mkdir( $dir, 0777, true ); }

$shots = [
	// [ seq, keywords, landscape, gps ]
	[ 1,  [ 'Prexies Jersey', '13', 'Photo Type', 'Action' ], false, true ],
	[ 2,  [ '13', '7', 'Action' ], false, false ],
	[ 3,  [ '22', 'Sideline' ], true, false ],
	[ 4,  [ 'Team' ], true, false ],
	[ 5,  [ '7', 'Action' ], false, false ],
	[ 6,  [ '#4', 'Portraits' ], false, false ],
	[ 7,  [ 'Prexies Jersey|13', 'Photo Type|Action' ], false, false ],
	[ 8,  [], false, false ],
];

foreach ( $shots as [ $seq, $keywords, $landscape, $gps ] ) {
	[ $w, $h ] = $landscape ? [ 6000, 4000 ] : [ 4000, 6000 ];
	$im = imagecreatetruecolor( $w, $h );
	// red/black diagonal gradient, so resized copies are easy to eyeball
	for ( $y = 0; $y < $h; $y += 8 ) {
		$t = $y / $h;
		$c = imagecolorallocate( $im, (int) ( 200 * ( 1 - $t ) + 20 ), (int) ( 16 * ( 1 - $t ) + 12 ), (int) ( 46 * ( 1 - $t ) + 14 ) );
		imagefilledrectangle( $im, 0, $y, $w, $y + 8, $c );
	}
	$white = imagecolorallocate( $im, 243, 239, 232 );
	imagefilledrectangle( $im, (int) ( $w * .1 ), (int) ( $h * .4 ), (int) ( $w * .9 ), (int) ( $h * .6 ), imagecolorallocate( $im, 11, 11, 12 ) );
	$label = sprintf( '%03d  %s', $seq, implode( ' ', $keywords ) ?: 'untagged' );
	for ( $s = 0; $s < 6; $s++ ) { // big-ish bitmap text: draw scaled copies of font 5
		imagestring( $im, 5, (int) ( $w * .12 ), (int) ( $h * .45 ) + $s * 30, $label, $white );
	}
	$name = sprintf( '%03d, Test Game_LP_%04d.jpg', $seq, 400 + $seq * 3 );
	$tmp  = $dir . '/tmp.jpg';
	imagejpeg( $im, $tmp, 85 );
	imagedestroy( $im );

	// IPTC keywords (2#025), the way Lightroom writes them
	$iptc = '';
	foreach ( $keywords as $kw ) {
		$iptc .= iptc_tag( 2, 25, $kw );
	}
	$data = $iptc ? iptcembed( $iptc, $tmp ) : file_get_contents( $tmp );
	if ( $gps ) {
		$data = add_gps_exif( $data );
	}
	file_put_contents( $dir . '/' . $name, $data );
	echo "made $name\n";
}
@unlink( $tmp );

function iptc_tag( int $rec, int $tag, string $value ): string {
	$len = strlen( $value );
	return chr( 0x1C ) . chr( $rec ) . chr( $tag ) . chr( $len >> 8 ) . chr( $len & 0xFF ) . $value;
}

/** Insert a minimal EXIF APP1 with a GPS IFD (latitude ref "N", 40°) right after SOI. */
function add_gps_exif( string $jpeg ): string {
	$le   = fn( $n, $b ) => $b === 2 ? pack( 'v', $n ) : pack( 'V', $n );
	// TIFF header (little endian), IFD0 at offset 8 with 1 entry: GPSInfo (0x8825) → GPS IFD offset
	$ifd0_off = 8;
	$gps_off  = $ifd0_off + 2 + 12 + 4;
	$tiff     = 'II' . $le( 42, 2 ) . $le( $ifd0_off, 4 );
	$tiff    .= $le( 1, 2 ) . $le( 0x8825, 2 ) . $le( 4, 2 ) . $le( 1, 4 ) . $le( $gps_off, 4 ) . $le( 0, 4 );
	// GPS IFD: 2 entries: GPSLatitudeRef ("N"), GPSLatitude (3 rationals)
	$rat_off  = $gps_off + 2 + 2 * 12 + 4;
	$tiff    .= $le( 2, 2 );
	$tiff    .= $le( 1, 2 ) . $le( 2, 2 ) . $le( 2, 4 ) . "N\0\0\0";
	$tiff    .= $le( 2, 2 ) . $le( 5, 2 ) . $le( 3, 4 ) . $le( $rat_off, 4 );
	$tiff    .= $le( 0, 4 );
	$tiff    .= $le( 40, 4 ) . $le( 1, 4 ) . $le( 10, 4 ) . $le( 1, 4 ) . $le( 0, 4 ) . $le( 1, 4 );
	$payload  = "Exif\0\0" . $tiff;
	$app1     = "\xFF\xE1" . pack( 'n', strlen( $payload ) + 2 ) . $payload;
	return substr( $jpeg, 0, 2 ) . $app1 . substr( $jpeg, 2 );
}

// A noisy (hard to compress) photo, so it's several MB and uploads in multiple chunks.
$im = imagecreatetruecolor( 2400, 3600 );
for ( $y = 0; $y < 3600; $y++ ) {
	for ( $x = 0; $x < 2400; $x++ ) {
		imagesetpixel( $im, $x, $y, mt_rand( 0, 0xFFFFFF ) );
	}
}
imagejpeg( $im, $dir . '/tmp.jpg', 85 );
imagedestroy( $im );
file_put_contents( $dir . '/009, Test Game_LP_0427.jpg', iptcembed( iptc_tag( 2, 25, '13' ) . iptc_tag( 2, 25, 'Sideline' ), $dir . '/tmp.jpg' ) );
@unlink( $dir . '/tmp.jpg' );
echo "made 009 (noisy, multi-chunk)\n";
