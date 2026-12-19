<?php
/**
 * Writes the scripts of the 5 guided videos of each demo patient (built by the engine from the analysis).
 * Usage, from a site with MAGEN Fit active: wp eval-file guiones.php <output.json>
 */
$out = $args[0] ?? 'guiones.json';
$all = array();
foreach ( array( 1, 2 ) as $n ) {
	$p     = Magen_Fit_Demo_Data::profile( $n );
	$d     = Magen_Fit_Engine::build( $p, Magen_Fit_Demo_Data::START );
	$all[] = array( 'code' => $p['codigo'], 'videos' => $d['mente']['videos'] );
}
file_put_contents( $out, wp_json_encode( $all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
echo $out . "\n";
