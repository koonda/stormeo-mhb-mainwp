<?php
/**
 * Plugin Name:       STORMEO – Must-Have Backup pro MainWP
 * Plugin URI:        https://github.com/koonda/stormeo-mhb-mainwp
 * Description:       Zapisuje plné zálohy z Must-Have Backup do MainWP Child Reports, takže se počítají v MainWP Pro Reports (tokeny [backup.created.*]).
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            STORMEO
 * Author URI:        https://stormeo.cz
 * License:           GPL-2.0-or-later
 * Text Domain:       stormeo-mhb-mainwp
 *
 * Jak to funguje:
 * - Must-Have Backup po vytvoření plné zálohy vyšle akci `mhbackup/snapshot_created( $snapshot_id, $manifest )`.
 * - MainWP Child Reports poslouchá obecnou akci `mainwp_backup( $destination, $message, $size, $status, $type )`
 *   (konektor `mainwp_backups`, kontext `backups`, loguje i z WP-Cronu) a Pro Reports z ní počítá zálohy.
 * - Plugin jen překládá jedno na druhé a doplní čas zálohy (`backup_time`), bez kterého konektor záznam zahodí. Na vnitřní soubory Must-Have Backup nesahá, z nastavení čte jen názvy cílů.
 *
 * Omezení: akce se vyšle po vytvoření zálohy, ne po nahrání na vzdálené úložiště (Must-Have Backup na to hook nemá).
 * Selhání nahrání hlásí Must-Have Backup e-mailem. Průběžné (inkrementální) zálohy se do reportu nezapisují.
 *
 * Filtry:
 * - `stormeo_mhb_mainwp_destination` (string $label, array $labels) — popisek cíle v reportu.
 * - `stormeo_mhb_mainwp_record` (array $record, string $snapshot_id, array $manifest) — úprava záznamu, `false` = nezapisovat.
 */

defined( 'ABSPATH' ) || exit;

const STORMEO_MHB_MAINWP_SEEN_OPTION = 'stormeo_mhb_mainwp_seen';
const STORMEO_MHB_MAINWP_SEEN_KEEP   = 20;

add_action( 'mhbackup/snapshot_created', 'stormeo_mhb_mainwp_on_snapshot', 20, 2 );

/**
 * Aktualizace z GitHub releases (plugin-update-checker), stejně jako stormeo-anim.
 * Release na GitHubu = update nabídnutý ve wp-adminu (a v MainWP) všech webů.
 */
require __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';

$stormeo_mhb_mainwp_update_checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
	'https://github.com/koonda/stormeo-mhb-mainwp/',
	__FILE__,
	'stormeo-mhb-mainwp',
	2 // Kontrola nové verze každé 2 h (výchozí 12 h).
);
$stormeo_mhb_mainwp_update_checker->getVcsApi()->enableReleaseAssets();

/**
 * Auto-update bez kliknutí: release se nainstaluje sám, jakmile ho WP cron (wp_update_plugins) uvidí.
 */
add_filter(
	'auto_update_plugin',
	function ( $update, $item ) {
		if ( isset( $item->plugin ) && plugin_basename( __FILE__ ) === $item->plugin ) {
			return true;
		}
		return $update;
	},
	10,
	2
);

/**
 * Po vytvoření plné zálohy zapíše záznam do MainWP Child Reports.
 *
 * @param mixed $snapshot_id ID snímku z Must-Have Backup.
 * @param mixed $manifest    Manifest snímku (pole).
 */
function stormeo_mhb_mainwp_on_snapshot( $snapshot_id = '', $manifest = array() ) {
	try {
		// Bez MainWP Child Reports nemá kdo záznam přijmout.
		if ( ! has_action( 'mainwp_backup' ) ) {
			return;
		}

		$manifest    = is_array( $manifest ) ? $manifest : array();
		$snapshot_id = is_scalar( $snapshot_id ) ? (string) $snapshot_id : '';
		if ( '' === $snapshot_id && isset( $manifest['snapshot_id'] ) && is_scalar( $manifest['snapshot_id'] ) ) {
			$snapshot_id = (string) $manifest['snapshot_id'];
		}
		$snapshot_id = sanitize_text_field( $snapshot_id );

		// Jen plné zálohy. Chybějící typ bereme jako plnou (hook se vysílá jen pro ně).
		$type = ( isset( $manifest['type'] ) && is_string( $manifest['type'] ) ) ? strtolower( $manifest['type'] ) : 'full';
		if ( 'full' !== $type ) {
			return;
		}

		// Stejný snímek nezapsat dvakrát (Pro Reports by ho počítal znovu).
		$seen = get_option( STORMEO_MHB_MAINWP_SEEN_OPTION, array() );
		if ( ! is_array( $seen ) ) {
			$seen = array();
		}
		if ( '' !== $snapshot_id && in_array( $snapshot_id, $seen, true ) ) {
			return;
		}

		$message = 'Must-Have Backup – plná záloha';
		if ( '' !== $snapshot_id ) {
			$message .= ' (' . $snapshot_id . ')';
		}

		$record = array(
			'destination' => stormeo_mhb_mainwp_destination(),
			'message'     => $message,
			'size'        => '', // Manifest velikost neobsahuje.
			'status'      => 'finished',
			'type'        => 'full',
		);

		$record = apply_filters( 'stormeo_mhb_mainwp_record', $record, $snapshot_id, $manifest );
		if ( ! is_array( $record ) ) {
			return;
		}
		$record = wp_parse_args( $record, array( 'destination' => '', 'message' => '', 'size' => '', 'status' => 'finished', 'type' => 'full' ) );

		// Čas zálohy: z manifestu, když je věrohodný, jinak teď.
		$backup_time = time();
		if ( isset( $manifest['created_at'] ) && is_numeric( $manifest['created_at'] ) ) {
			$created = (int) $manifest['created_at'];
			if ( $created > $backup_time - 2 * DAY_IN_SECONDS && $created <= $backup_time + 60 ) {
				$backup_time = $created;
			}
		}

		// Child Reports (konektor mainwp_backups) záznam bez `backup_time` tiše zahodí, akce `mainwp_backup`
		// ho ale nepředává. Doplníme ho přes filtr konektoru, jen pro tento jeden záznam.
		$inject_time = function ( $data ) use ( $backup_time ) {
			if ( is_array( $data ) && isset( $data['connector'], $data['action'] ) && 'mainwp_backups' === $data['connector'] && 'mainwp_backup' === $data['action'] ) {
				if ( ! is_array( $data['args'] ) ) {
					$data['args'] = array();
				}
				$data['args']['backup_time'] = $backup_time;
			}
			return $data;
		};
		$inserted     = false;
		$watch_insert = function ( $record_id, $record_arr = array() ) use ( &$inserted ) {
			if ( is_array( $record_arr ) && isset( $record_arr['connector'], $record_arr['action'] ) && 'mainwp_backups' === $record_arr['connector'] && 'mainwp_backup' === $record_arr['action'] ) {
				$inserted = true;
			}
		};
		add_filter( 'wp_mainwp_stream_log_data', $inject_time, 10 );
		add_action( 'wp_mainwp_stream_record_inserted', $watch_insert, 10, 2 );

		try {
			do_action(
				'mainwp_backup',
				(string) $record['destination'],
				(string) $record['message'],
				(string) $record['size'],
				(string) $record['status'],
				(string) $record['type']
			);
		} finally {
			remove_filter( 'wp_mainwp_stream_log_data', $inject_time, 10 );
			remove_action( 'wp_mainwp_stream_record_inserted', $watch_insert, 10 );
		}

		if ( ! $inserted ) {
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'stormeo-mhb-mainwp: MainWP Child Reports záznam neuložil (snímek ' . $snapshot_id . ').' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return;
		}

		if ( '' !== $snapshot_id ) {
			$seen[] = $snapshot_id;
			update_option( STORMEO_MHB_MAINWP_SEEN_OPTION, array_slice( $seen, -STORMEO_MHB_MAINWP_SEEN_KEEP ), false );
		}
	} catch ( \Throwable $e ) {
		// Záznam do reportu nesmí nikdy shodit zálohu.
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'stormeo-mhb-mainwp: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}

/**
 * Popisek cíle zálohy: názvy zapnutých úložišť z nastavení Must-Have Backup (např. „Google Drive“).
 *
 * @return string
 */
function stormeo_mhb_mainwp_destination() {
	$labels  = array();
	$options = get_option( 'mhbackup_options' );
	$list    = ( is_array( $options ) && isset( $options['storages'] ) ) ? $options['storages'] : null;
	if ( is_string( $list ) ) {
		$list = json_decode( $list, true );
	}

	if ( is_array( $list ) ) {
		foreach ( $list as $storage ) {
			if ( ! is_array( $storage ) ) {
				continue;
			}
			if ( isset( $storage['enabled'] ) && ! $storage['enabled'] ) {
				continue;
			}
			foreach ( array( 'label', 'driver', 'id' ) as $field ) {
				if ( isset( $storage[ $field ] ) && is_string( $storage[ $field ] ) && '' !== trim( $storage[ $field ] ) ) {
					$labels[] = sanitize_text_field( $storage[ $field ] );
					break;
				}
			}
		}
	}

	$labels = array_values( array_unique( $labels ) );
	$label  = $labels ? implode( ', ', $labels ) : 'Must-Have Backup';

	return (string) apply_filters( 'stormeo_mhb_mainwp_destination', $label, $labels );
}
