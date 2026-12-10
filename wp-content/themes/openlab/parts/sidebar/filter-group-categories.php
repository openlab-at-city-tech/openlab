<?php
$group_type  = openlab_get_group_directory_group_type();
if ( 'not-archive' === $group_type ) {
	$group_type = '';
}

$group_terms = bpcgc_get_terms_by_group_type( $group_type );

$group_terms = array_filter(
	$group_terms,
	function( $term ) {
		if ( ! openlab_is_resources_directory() ) {
			return true;
		}

		return ! in_array( $term->slug, [ 'resource' ], true );
	}
);

$option_value_bpcgc = openlab_get_current_filter( 'cat' );
?>

<?php if ( $group_terms ) : ?>
	<div class="styled-select">
		<label for="<?php echo esc_attr( openlab_directory_filter_id( 'bp-group-categories-select' ) ); ?>" class="sr-only"><?php echo esc_html_e( 'Select: Category', 'openlab-theme' ); ?></label>
		<select name="cat" class="last-select" id="<?php echo esc_attr( openlab_directory_filter_id( 'bp-group-categories-select' ) ); ?>">
			<option value="" <?php selected( '', $option_value_bpcgc ) ?>><?php esc_html_e( 'Category', 'openlab-theme' ); ?></option>
			<option value='cat_all' <?php selected( 'cat_all', $option_value_bpcgc ); ?>><?php esc_html_e( 'All', 'openlab-theme' ); ?></option>
			<?php foreach ( $group_terms as $term ) : ?>
				<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $option_value_bpcgc, $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
<?php endif; ?>
