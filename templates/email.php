<?php
/**
 * Lifecycle Automation email template. Inline styles only (email clients drop <style> in many cases);
 * the media query is a progressive enhancement for phones.
 *
 * Variables: $vars array (subject, heading, body, button, link, color, shop, footer, unsubscribe).
 * heading/body/button were escaped when merged; they still pass wp_kses_post here.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

$fltd_color = sanitize_hex_color( $vars['color'] );
$fltd_color = $fltd_color ? $fltd_color : '#1f6f78';
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?php echo esc_html( $vars['subject'] ); ?></title>
<style>
@media only screen and (max-width: 620px) {
	.fltd-mail-card { border-radius: 0 !important; }
	.fltd-mail-pad { padding: 24px 20px !important; }
	.fltd-mail-h1 { font-size: 24px !important; }
	.fltd-mail-btn a { display: block !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background:#eef3f4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f4;">
<tr><td align="center" style="padding:24px 12px;">
	<table role="presentation" class="fltd-mail-card" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #dbe4e7;">
		<tr><td style="height:6px;background:<?php echo esc_attr( $fltd_color ); ?>;line-height:6px;font-size:0;">&nbsp;</td></tr>
		<tr><td class="fltd-mail-pad" style="padding:28px 40px 4px;font-family:'Atkinson Hyperlegible Next',Inter,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;font-weight:700;letter-spacing:0.02em;color:<?php echo esc_attr( $fltd_color ); ?>;">
			<?php echo esc_html( $vars['shop'] ); ?>
		</td></tr>
		<tr><td class="fltd-mail-pad" style="padding:8px 40px 32px;font-family:'Atkinson Hyperlegible Next',Inter,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1b2a33;">
			<?php if ( '' !== $vars['heading'] ) : ?>
				<h1 class="fltd-mail-h1" style="margin:0 0 16px;font-size:28px;line-height:1.25;font-weight:700;color:#10222b;"><?php echo wp_kses_post( $vars['heading'] ); ?></h1>
			<?php endif; ?>
			<div style="font-size:17px;line-height:1.6;color:#2b3d47;">
				<?php echo wp_kses_post( $vars['body'] ); ?>
			</div>
			<?php if ( '' !== $vars['button'] && '' !== $vars['link'] ) : ?>
				<table role="presentation" cellpadding="0" cellspacing="0" class="fltd-mail-btn" style="margin:24px 0 8px;">
					<tr><td style="border-radius:10px;background:<?php echo esc_attr( $fltd_color ); ?>;">
						<a href="<?php echo esc_url( $vars['link'] ); ?>" style="display:inline-block;padding:14px 28px;font-size:17px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;text-align:center;"><?php echo wp_kses_post( $vars['button'] ); ?></a>
					</td></tr>
				</table>
			<?php endif; ?>
		</td></tr>
	</table>
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
		<tr><td style="padding:18px 24px;font-family:'Atkinson Hyperlegible Next',Inter,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.6;color:#4f6069;text-align:center;">
			<?php if ( '' !== $vars['footer'] ) : ?>
				<?php echo nl2br( esc_html( $vars['footer'] ) ); ?><br>
			<?php endif; ?>
			<?php if ( '' !== $vars['unsubscribe'] ) : ?>
				<?php esc_html_e( 'You get this email because you shopped with us.', 'edevrun-customer-lifecycle-automation' ); ?>
				<a href="<?php echo esc_url( $vars['unsubscribe'] ); ?>" style="color:#4f6069;text-decoration:underline;"><?php esc_html_e( 'Stop these emails', 'edevrun-customer-lifecycle-automation' ); ?></a>
			<?php endif; ?>
			<?php if ( ! empty( $vars['credit'] ) ) : ?>
				<br><a class="fltd-mail-credit" href="<?php echo esc_url( $vars['credit'] ); ?>" style="color:#6b7a82;font-size:13px;text-decoration:underline;"><?php esc_html_e( 'Powered by eDevRun Lifecycle Automation', 'edevrun-customer-lifecycle-automation' ); ?></a>
			<?php endif; ?>
		</td></tr>
	</table>
</td></tr>
</table>
</body>
</html>
