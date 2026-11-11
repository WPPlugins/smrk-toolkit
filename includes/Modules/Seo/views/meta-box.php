<?php
/**
 * @var \WP_Post $post
 * @var string $title
 * @var string $description
 * @var string $noindex
 * @var string $og_title
 * @var string $og_description
 * @var int $title_limit
 * @var int $description_limit
 * @var bool $post_type_noindex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="smrk-seo-meta-box">
	<p>
		<label for="smrk_seo_title"><strong><?php esc_html_e( 'Meta title', 'smrk-toolkit' ); ?></strong></label>
		<input
			type="text"
			id="smrk_seo_title"
			name="smrk_seo_title"
			class="widefat"
			value="<?php echo esc_attr( $title ); ?>"
			placeholder="{{ title }} {{ sep }} {{ site.title }}"
			data-smrk-limit="<?php echo esc_attr( $title_limit ); ?>"
		>
		<p class="smrk-seo-preview">
			<?php esc_html_e( 'Náhled:', 'smrk-toolkit' ); ?>
			<strong id="smrk-seo-title-preview"></strong>
		</p>
		<span class="description"><?php esc_html_e( 'Můžeš použít proměnné: {{ title }} (výchozí název), {{ site.title }} (název webu), {{ site.description }} (popis webu), {{ sep }} (oddělovač).', 'smrk-toolkit' ); ?></span>
	</p>
	<p>
		<label for="smrk_seo_description"><strong><?php esc_html_e( 'Meta popis', 'smrk-toolkit' ); ?></strong></label>
		<textarea id="smrk_seo_description" name="smrk_seo_description" class="widefat" rows="3" data-smrk-limit="<?php echo esc_attr( $description_limit ); ?>"><?php echo esc_textarea( $description ); ?></textarea>
		<span class="description"><?php esc_html_e( 'Prázdné = automaticky se použije úryvek (excerpt) příspěvku, pokud existuje.', 'smrk-toolkit' ); ?></span>
	</p>
	<p>
		<label<?php echo $post_type_noindex ? ' class="is-disabled" title="' . esc_attr__( 'Celý tenhle CPT je nastaven jako skrytý pro vyhledávače (SMRK — SEO → Nastavení).', 'smrk-toolkit' ) . '"' : ''; ?>>
			<input type="checkbox" name="smrk_seo_noindex" value="1" <?php checked( $post_type_noindex || '1' === $noindex ); ?> <?php disabled( $post_type_noindex ); ?>>
			<?php esc_html_e( 'Skrýt pro vyhledávače (noindex)', 'smrk-toolkit' ); ?>
		</label>
	</p>
	<hr>
	<?php $has_custom_og = ( '' !== trim( (string) $og_title ) ) || ( '' !== trim( (string) $og_description ) ); ?>
	<p>
		<label>
			<input type="checkbox" id="smrk_seo_og_custom" <?php checked( $has_custom_og ); ?>>
			<?php esc_html_e( 'Vlastní OG meta', 'smrk-toolkit' ); ?>
		</label>
	</p>
	<div id="smrk-seo-og-fields" <?php echo $has_custom_og ? '' : 'hidden'; ?>>
		<p>
			<label for="smrk_seo_og_title"><strong><?php esc_html_e( 'OG titulek', 'smrk-toolkit' ); ?></strong></label>
			<input type="text" id="smrk_seo_og_title" name="smrk_seo_og_title" class="widefat" value="<?php echo esc_attr( $og_title ); ?>" placeholder="<?php esc_attr_e( 'Prázdné = meta title / název', 'smrk-toolkit' ); ?>" data-smrk-limit="<?php echo esc_attr( $title_limit ); ?>">
		</p>
		<p>
			<label for="smrk_seo_og_description"><strong><?php esc_html_e( 'OG popis', 'smrk-toolkit' ); ?></strong></label>
			<textarea id="smrk_seo_og_description" name="smrk_seo_og_description" class="widefat" rows="3" placeholder="<?php esc_attr_e( 'Prázdné = meta popis', 'smrk-toolkit' ); ?>" data-smrk-limit="<?php echo esc_attr( $description_limit ); ?>"><?php echo esc_textarea( $og_description ); ?></textarea>
		</p>
		<p class="description">
			<?php esc_html_e( 'OG obrázek: náhledový obrázek příspěvku, jinak výchozí obrázek z globálního nastavení SEO modulu.', 'smrk-toolkit' ); ?>
		</p>
	</div>
</div>
