<?php
/** Dev only: print what the plugin did with a gallery's photos. Usage: wp eval-file .../check-gallery.php <gallery_id> */
$g = (int) ( $args[0] ?? 0 );
echo 'terms: ', implode( ', ', array_map( fn( $t ) => $t->taxonomy . ':' . $t->name, wp_get_object_terms( $g, [ 'sport', 'level', 'season' ] ) ) ), PHP_EOL;
foreach ( Prexies\Galleries\gallery_photo_ids( $g, true ) as $id ) {
	$m   = wp_get_attachment_metadata( $id );
	$f   = get_attached_file( $id );
	$gps = @exif_read_data( $f, 'GPS', false );
	printf(
		"%-28s order=%-3d sizes=%-38s %5dx%-5d gps=%-7s stripped=%s\n",
		get_post_meta( $id, '_px_source_name', true ),
		get_post_field( 'menu_order', $id ),
		implode( ',', array_keys( $m['sizes'] ?? [] ) ),
		$m['width'], $m['height'],
		empty( $gps['GPSLatitudeRef'] ) ? 'none' : 'PRESENT',
		get_post_meta( $id, '_prexies_gps_stripped', true ) ? 'yes' : '-'
	);
}
