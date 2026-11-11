<?php
/**
 * @var \Smrk\Modules\MediaFolders\MediaFoldersModule $module
 * @var int $folder_count
 * @var int $organized
 * @var int $uncategorized
 * @var int $total
 */

use Smrk\Support\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smrk-settings">
	<h1><?php echo esc_html( $module->heading( __( 'Média adresáře', 'smrk-toolkit' ) ) ); ?></h1>

	<?php Conflicts::render_notice( $module->conflicts() ); ?>

	<div class="smrk-module-page">
		<div class="smrk-module-page__intro">
			<p>
				<?php esc_html_e( 'Složky pro organizaci Media Library — vlastní ovládání žije přímo na stránce Média, žádné nastavení tady dělat nemusíš.', 'smrk-toolkit' ); ?>
			</p>
		</div>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Složky', 'smrk-toolkit' ); ?></th>
					<td><?php echo esc_html( (string) $folder_count ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Zařazené soubory', 'smrk-toolkit' ); ?></th>
					<td><?php echo esc_html( (string) $organized ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Nezařazené soubory', 'smrk-toolkit' ); ?></th>
					<td><?php echo esc_html( (string) $uncategorized ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Celkem souborů', 'smrk-toolkit' ); ?></th>
					<td><?php echo esc_html( (string) $total ); ?></td>
				</tr>
			</tbody>
		</table>

		<p>
			<a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Přejít do Médií', 'smrk-toolkit' ); ?>
			</a>
		</p>
	</div>
</div>
