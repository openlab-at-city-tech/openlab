<?php
$group_type = openlab_get_group_directory_group_type();
$group_slug = $group_type . 's';

$is_people = 'people' === get_queried_object()->post_name;
$is_search = openlab_is_search_results_page();

if ( $is_search ) {
	$sidebar_title = 'Search';
} elseif ( $is_people ) {
    $group_type = "people";
    $group_slug = $group_type;
    $sidebar_title = 'Find People';
} elseif ( openlab_is_resources_directory() ) {
	// The Resources directory functionally mimics the Projects directory.
	$group_type    = 'project';
	$sidebar_title = 'Find a Resource';
} else {
    $sidebar_title = 'Find a ' . ucfirst( $group_type );
}

$reset_url = '';
if ( bp_is_members_directory() ) {
	$reset_url = home_url( 'people' );
} elseif ( openlab_is_search_results_page() ) {
	$reset_url = home_url( 'search' );
} elseif ( openlab_is_resources_directory() ) {
	$reset_url = home_url( 'resources' );
} else {
	$reset_url = home_url( $group_slug );
}

?>

<h2 class="sidebar-title"><?php echo $sidebar_title; ?></h2>
<div class="sidebar-block">
    <div class="filter">
        <form id="<?php echo esc_attr( openlab_directory_filter_id( 'group_seq_form' ) ); ?>" name="group_seq_form" action="#" method="get">
			<?php get_template_part( 'parts/sidebar/filter-search' ); ?>

            <div id="<?php echo esc_attr( openlab_directory_filter_id( 'sidebarCustomSelect' ) ); ?>" class="styled-select-parent">
				<p>Narrow down your results using some of the filters below.</p>

				<?php if ( $is_search ) : ?>
					<?php get_template_part( 'parts/sidebar/filter-group-type' ); ?>
				<?php endif; ?>

				<div class="styled-select" id="<?php echo esc_attr( openlab_directory_filter_id( 'schoolSelect' ) ); ?>">
					<?php
					set_query_var( 'academic_unit_type', 'school' );
					get_template_part( 'parts/sidebar/filter-academic-unit' );
					?>
				</div>

				<?php if ( 'course' !== $group_type ) : ?>
					<div class="styled-select" id="<?php echo esc_attr( openlab_directory_filter_id( 'officeSelect' ) ); ?>">
						<?php
						set_query_var( 'academic_unit_type', 'office' );
						get_template_part( 'parts/sidebar/filter-academic-unit' );
						?>
					</div>
				<?php endif; ?>

				<div class="styled-select" id="<?php echo esc_attr( openlab_directory_filter_id( 'departmentSelect' ) ); ?>">
					<?php
					set_query_var( 'academic_unit_type', 'department' );
					get_template_part( 'parts/sidebar/filter-academic-unit' );
					?>
				</div>

				<?php if ( ! $is_people && function_exists( 'bpcgc_get_terms_by_group_type' ) ) :  ?>
					<?php get_template_part( 'parts/sidebar/filter-group-categories' ); ?>
				<?php endif; ?>

				<?php if ( $group_type == 'course' || $is_search ) : ?>
					<?php get_template_part( 'parts/sidebar/filter-term' ); ?>
				<?php endif; ?>

				<?php if ( $group_type === 'portfolio' || $is_people || $is_search ) : ?>
					<?php get_template_part( 'parts/sidebar/filter-member-type' ); ?>
				<?php endif; ?>

				<?php if ( 'portfolio' !== $group_type && ( ! $is_people || $is_search ) ) : ?>
					<?php get_template_part( 'parts/sidebar/filter-active-status' ); ?>
				<?php endif; ?>

				<?php get_template_part( 'parts/sidebar/filter-sort' ); ?>

				<?php if ( ! $is_people ) : ?>
					<?php get_template_part( 'parts/sidebar/filter-open-cloneable' ); ?>
					<?php get_template_part( 'parts/sidebar/filter-badges' ); ?>
				<?php endif; ?>
            </div>

			<div class="sidebar-buttons">
				<input class="btn btn-primary" type="submit" onchange="document.forms['group_seq_form'].submit();" value="Submit">
				<input class="btn btn-default" type="button" value="Reset" onClick="window.location.href = '<?php echo esc_html( $reset_url )?>'">
			</div>
        </form>
    </div><!--filter-->
</div>
<?php
