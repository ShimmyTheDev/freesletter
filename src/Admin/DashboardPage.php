<?php
/**
 * Overview page.
 *
 * @package Freesletter
 */

namespace Freesletter\Admin;

use Freesletter\Analytics;
use Freesletter\Campaigns;
use Freesletter\Queue;
use Freesletter\Settings;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Key numbers, list growth and the latest campaigns.
 */
final class DashboardPage {

	/**
	 * Show the page.
	 */
	public static function show(): void {
		$counts    = Subscribers::counts();
		$growth    = Analytics::growth( 30 );
		$joined    = array_sum( array_column( $growth, 'joined' ) );
		$left      = array_sum( array_column( $growth, 'left' ) );
		$campaigns = array_slice( Campaigns::all(), 0, 5 );
		$stats     = Analytics::campaigns( wp_list_pluck( $campaigns, 'id' ) );
		$room      = Queue::room_this_hour();
		$tiles     = array(
			array( __( 'Confirmed subscribers', 'freesletter' ), number_format_i18n( $counts['confirmed'] ) ),
			array( __( 'Waiting for confirmation', 'freesletter' ), number_format_i18n( $counts['pending'] ) ),
			array( __( 'Joined in 30 days', 'freesletter' ), number_format_i18n( $joined ) ),
			array( __( 'Left in 30 days', 'freesletter' ), number_format_i18n( $left ) ),
			array( __( 'Emails left this hour', 'freesletter' ), PHP_INT_MAX === $room ? __( 'No limit', 'freesletter' ) : number_format_i18n( $room ) ),
		);
		if ( Settings::get( 'coupon_enabled' ) ) {
			$coupons = Analytics::coupons();
			$tiles[] = array( __( 'Signup coupons used', 'freesletter' ), number_format_i18n( $coupons['used'] ) . ' / ' . number_format_i18n( $coupons['issued'] ) );
			$tiles[] = array( __( 'Orders with those coupons', 'freesletter' ), Admin::money( $coupons['revenue'] ) );
		}
		?>
<div class="wrap freesletter">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Newsletter overview', 'freesletter' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( Admin::url( 'campaigns', array( 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'New campaign', 'freesletter' ); ?></a>
	<hr class="wp-header-end">
	<div class="freesletter-tiles">
		<?php foreach ( $tiles as $tile ) : ?>
			<div class="freesletter-tile"><span><?php echo esc_html( $tile[0] ); ?></span><strong><?php echo esc_html( $tile[1] ); ?></strong></div>
		<?php endforeach; ?>
	</div>
	<div class="freesletter-card">
		<h2><?php esc_html_e( 'List growth, last 30 days', 'freesletter' ); ?></h2>
		<?php self::chart( $growth ); ?>
	</div>
	<div class="freesletter-card">
		<h2><?php esc_html_e( 'Latest campaigns', 'freesletter' ); ?></h2>
		<?php CampaignsPage::table( $campaigns, $stats ); ?>
	</div>
	<div class="freesletter-card">
		<h2><?php esc_html_e( 'Add the signup form to your site', 'freesletter' ); ?></h2>
		<p><?php esc_html_e( 'Use the "Newsletter signup" block, the widget with the same name, or this shortcode:', 'freesletter' ); ?> <code>[freesletter]</code></p>
		<p><?php esc_html_e( 'With options:', 'freesletter' ); ?> <code>[freesletter lists="1,2" choose="yes" heading="Hello" description="Once a month."]</code></p>
	</div>
</div>
		<?php
	}

	/**
	 * Bars per day: joined above the line, left below it.
	 *
	 * @param array $growth Data from Analytics::growth().
	 */
	private static function chart( array $growth ): void {
		$up    = max( 1, ...array_values( array_column( $growth, 'joined' ) ) );
		$down  = max( 0, ...array_values( array_column( $growth, 'left' ) ) );
		$scale = 150 / ( $up + $down );
		$base  = 10 + $up * $scale;
		$step  = 26;
		$bar   = static function ( float $x, float $y, float $h, bool $is_up ): string {
			// Rounded at the data end, square at the baseline.
			$r = min( 4, $h );
			return $is_up
				? sprintf( 'M%1$.1f %2$.1fV%3$.1fq0 -%5$.1f %5$.1f -%5$.1fh%4$.1fq%5$.1f 0 %5$.1f %5$.1fV%2$.1fz', $x, $y, $y - $h + $r, 18 - 2 * $r, $r )
				: sprintf( 'M%1$.1f %2$.1fV%3$.1fq0 %5$.1f %5$.1f %5$.1fh%4$.1fq%5$.1f 0 %5$.1f -%5$.1fV%2$.1fz', $x, $y, $y + $h - $r, 18 - 2 * $r, $r );
		};
		?>
<div class="freesletter-legend"><span><i class="joined"></i><?php esc_html_e( 'Joined', 'freesletter' ); ?></span><span><i class="left"></i><?php esc_html_e( 'Left', 'freesletter' ); ?></span></div>
<div class="freesletter-chart">
<svg viewBox="0 0 830 200" role="img" aria-label="<?php esc_attr_e( 'Subscribers who joined and left per day. The same numbers are in the table below.', 'freesletter' ); ?>">
	<line x1="40" x2="820" y1="10" y2="10" class="grid"/><text x="34" y="14" text-anchor="end"><?php echo esc_html( number_format_i18n( $up ) ); ?></text>
	<line x1="40" x2="820" y1="<?php echo (float) $base; ?>" y2="<?php echo (float) $base; ?>" class="axis"/><text x="34" y="<?php echo (float) $base + 4; ?>" text-anchor="end">0</text>
		<?php if ( $down ) : ?>
	<line x1="40" x2="820" y1="160" y2="160" class="grid"/><text x="34" y="164" text-anchor="end"><?php echo esc_html( number_format_i18n( $down ) ); ?></text>
		<?php endif; ?>
		<?php
		$i = 0;
		foreach ( $growth as $day => $n ) :
			$x     = 44 + $i * $step;
			$label = wp_date( 'j M', strtotime( $day . ' 12:00' ) );
			/* translators: 1: day, 2: number who joined, 3: number who left */
			$tip = sprintf( __( '%1$s: %2$s joined, %3$s left', 'freesletter' ), $label, number_format_i18n( $n['joined'] ), number_format_i18n( $n['left'] ) );
			?>
	<g class="day" data-tip="<?php echo esc_attr( $tip ); ?>"><rect x="<?php echo (int) $x - 4; ?>" y="0" width="<?php echo (int) $step; ?>" height="180" class="hit"/>
			<?php if ( $n['joined'] ) : ?>
		<path class="joined" d="<?php echo esc_attr( $bar( $x, $base - 1, $n['joined'] * $scale, true ) ); ?>"/>
			<?php endif; ?>
			<?php if ( $n['left'] ) : ?>
		<path class="left" d="<?php echo esc_attr( $bar( $x, $base + 1, $n['left'] * $scale, false ) ); ?>"/>
			<?php endif; ?>
	</g>
			<?php if ( 0 === $i % 7 ) : ?>
	<text x="<?php echo (int) $x + 9; ?>" y="192" text-anchor="middle"><?php echo esc_html( $label ); ?></text>
				<?php
			endif;
			++$i;
		endforeach;
		?>
</svg>
<div class="freesletter-tip" hidden></div>
</div>
<details><summary><?php esc_html_e( 'Show as a table', 'freesletter' ); ?></summary>
<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Day', 'freesletter' ); ?></th><th><?php esc_html_e( 'Joined', 'freesletter' ); ?></th><th><?php esc_html_e( 'Left', 'freesletter' ); ?></th></tr></thead><tbody>
		<?php foreach ( array_reverse( $growth ) as $day => $n ) : ?>
	<tr><td><?php echo esc_html( $day ); ?></td><td><?php echo (int) $n['joined']; ?></td><td><?php echo (int) $n['left']; ?></td></tr>
		<?php endforeach; ?>
</tbody></table></details>
		<?php
	}
}
