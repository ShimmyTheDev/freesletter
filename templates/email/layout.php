<?php
/**
 * Email layout for all built-in templates.
 *
 * To replace one, copy this file to freesletter/{template}.php in your theme,
 * for example freesletter/announcement.php.
 *
 * Variables, already escaped where they hold text: $template, $content, $heading, $preheader,
 * $footer, $brand, $on_brand, $background, $logo, $site_name.
 *
 * @package Freesletter
 */

defined( 'ABSPATH' ) || exit;

$freesletter_plain  = 'plain' === $template;
$freesletter_banner = in_array( $template, array( 'announcement', 'promo', 'coupon' ), true );
// phpcs:disable WordPress.Security.EscapeOutput -- Prepared by Renderer::build().
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?php echo $heading; ?></title>
<style>@media (max-width:620px){.fl-pad{padding:20px!important}}</style>
</head>
<body style="margin:0;padding:0;background:<?php echo $freesletter_plain ? '#ffffff' : esc_attr( $background ); ?>">
<?php if ( $preheader ) : ?>
<div data-preheader="1" style="display:none;max-height:0;overflow:hidden;opacity:0"><?php echo $preheader; ?></div>
<?php endif; ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="<?php echo $freesletter_plain ? 'left' : 'center'; ?>" style="padding:<?php echo $freesletter_plain ? '16px' : '24px 12px'; ?>">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;<?php echo $freesletter_plain ? '' : 'border-radius:10px;overflow:hidden'; ?>">
<?php if ( ! $freesletter_plain ) : ?>
<tr><td class="fl-pad" align="center" style="padding:24px 32px;font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:bold;color:#111827">
	<?php if ( $logo ) : ?>
		<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" style="max-width:200px;max-height:80px;height:auto;border:0">
	<?php else : ?>
		<?php echo $site_name; ?>
	<?php endif; ?>
</td></tr>
<?php endif; ?>
<?php if ( $heading && ! $freesletter_plain ) : ?>
<tr><td class="fl-pad" align="<?php echo $freesletter_banner ? 'center' : 'left'; ?>" style="padding:<?php echo $freesletter_banner ? '40px 32px' : '8px 32px 0'; ?>;font-family:Arial,Helvetica,sans-serif;<?php echo $freesletter_banner ? 'background:' . esc_attr( $brand ) . ';color:' . esc_attr( $on_brand ) : 'color:#111827'; ?>">
	<h1 style="margin:0;font-size:28px;line-height:1.25"><?php echo $heading; ?></h1>
</td></tr>
<?php endif; ?>
<tr><td class="fl-pad" style="padding:<?php echo $freesletter_plain ? '0' : '28px 32px'; ?>;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1f2937">
<?php echo $content; ?>
</td></tr>
</table>
<?php echo $footer; ?>
</td></tr></table>
</body>
</html>
