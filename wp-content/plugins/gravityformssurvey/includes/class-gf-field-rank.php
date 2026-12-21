<?php

if ( ! class_exists( 'GFForms' ) ) {
	die();
}

class GF_Field_Rank extends GF_Field {

	public $type = 'rank';

	/**
	 * Indicates if this field supports state validation.
	 *
	 * @since 4.2.3
	 *
	 * @var bool
	 */
	protected $_supports_state_validation = true;

	/*
	 * Indicates if the filter to modify repeater sub field input has been added.
	 *
	 * @since 4.2.1
	 */
	private static $filter_added = false;

	/**
	 * Whether the field can be used in a repeater.
	 *
	 * @since 4.2.3
	 *
	 * @var bool
	 */
	public $repeatable = false;

	/**
	 * Constructor.
	 *
	 * @since 4.2.1
	 *
	 * @param array $data The field data.
	 */
	public function __construct( $data = array() ) {
		parent::__construct( $data );

		if ( ! self::$filter_added ) {
			add_filter( 'gform_repeater_sub_field_input', array( $this, 'get_repeater_sub_field_input' ), 10, 7 );
			self::$filter_added = true;
		}

	}

	// # FORM EDITOR & FIELD MARKUP -------------------------------------------------------------------------------------

	/**
	 * Prevent the field button being added.
	 *
	 * @return array
	 */
	public function get_form_editor_button() {
		return array();
	}

	/**
	 * Return the settings which should be available on the field in the form editor.
	 *
	 * @return array
	 */
	function get_form_editor_field_settings() {
		return array(
			'choices_setting',
		);
	}

	/**
	 * Conditional logic is supported.
	 *
	 * @return bool
	 */
	public function is_conditional_logic_supported() {
		return true;
	}

	/**
	 * Returns the field inner markup.
	 *
	 * @param array $form The Form Object currently being processed.
	 * @param string|array $value The field value. From default/dynamic population, $_POST, or a resumed incomplete submission.
	 * @param null|array $entry Null or the Entry Object currently being edited.
	 *
	 * @return string
	 */
	public function get_field_input( $form, $value = '', $entry = null ) {
		$form_id       = absint( $form['id'] );
		$is_admin      = $this->is_entry_detail() || $this->is_form_editor();
		$disabled_text = $is_admin ? 'disabled="disabled"' : '';

		$id       = $this->id;
		$field_id = $form_id == 0 ? "gsurvey-rank-$id" : 'gsurvey-rank-' . $form_id . "-$id";

		$hidden_input = sprintf( "<input type='hidden' id='%s-hidden' name='input_%d' />", $field_id, $this->id );

		return sprintf( "<div class='ginput_container ginput_container_rank'><ul class='gsurvey-rank' id='%s'>%s</ul>%s</div>", $field_id, $this->get_rank_choices( $value, $disabled_text, $form_id ), $hidden_input );
	}

	/**
	 * Returns the input ID to be assigned to the field label for attribute.
	 *
	 * @param array $form The Form Object currently being processed.
	 *
	 * @return string
	 */
	public function get_first_input_id( $form ) {
		return '';
	}

	/**
	 * Returns the markup for the rank choices.
	 *
	 * @param string|array $value         The field value. From default/dynamic population, $_POST, or a resumed incomplete submission.
	 * @param string       $disabled_text The input disabled attribute when in the form editor or entry detail page.
	 * @param int          $form_id       The ID of the current form.
	 *
	 * @return string
	 */
	public function get_rank_choices( $value, $disabled_text, $form_id ) {
		$choices = $this->get_ordered_choices( $value );
		$content = '';

		if ( ! empty( $choices ) ) {
			$is_entry_detail = $this->is_entry_detail();
			$is_form_editor  = $this->is_form_editor();
			$choice_id       = 0;
			$count           = 1;

			foreach ( $choices as $choice ) {

				if ( $is_entry_detail || $is_form_editor || $form_id == 0 ) {
					$id = $this->id . '_' . $choice_id ++;
				} else {
					$id = $form_id . '_' . $this->id . '_' . $choice_id ++;
				}

				$field_value = ! empty( $choice['value'] ) || $this->enableChoiceValue ? $choice['value'] : $choice['text'];

				$content .= sprintf(
					"<li data-index='%s' class='gform-field-label gform-field-label--type-inline gsurvey-rank-choice choice_%s' id='%s'>%s</li>",
					$choice_id,
					$id,
					esc_attr( $field_value ),
					wp_kses_post( $choice['text'] )
				);

				if ( $is_form_editor && $count >= 5 ) {
					break;
				}

				$count ++;
			}

			$total = sizeof( $choices );
			if ( $is_form_editor && ( $count < $total ) ) {
				$content .= sprintf(
					"<li class='gchoice_total'>%s</li>",
					sprintf(
						// translators: %1$d represents item count, %2$d represents total items.
						esc_html__( '%1$d of %2$d items shown. Edit field to view all', 'gravityforms' ),
						$count,
						$total
					)
				);
			}
		}

		return $content;
	}

	/**
	 * Returns an array of choices to be used when preparing the field markup.
	 *
	 * @since 3.5
	 *
	 * @param string $value A comma separated string containing the user ordered choice values.
	 *
	 * @return array
	 */
	public function get_ordered_choices( $value ) {
		if ( empty( $this->choices ) || ! is_array( $this->choices ) ) {
			return array();
		}

		if ( empty( $value ) ) {
			return $this->choices;
		}

		$values = explode( ',', wp_strip_all_tags( $value ) );

		if ( empty( $values ) ) {
			return $this->choices;
		}

		$original_choices = $this->choices;
		$ordered_choices  = array();

		foreach ( $values as $value ) {
			foreach ( $original_choices as $key => $choice ) {
				if ( GFFormsModel::choice_value_match( $this, $choice, $value ) ) {
					$ordered_choices[] = $choice;
					unset( $original_choices[ $key ] );
					continue 2;
				}
			}
		}

		// Returning the field choices if the posted value was tampered with.
		if ( count( $ordered_choices ) !== count( $this->choices ) ) {
			return $this->choices;
		}

		return $ordered_choices;
	}

	/**
	 * Modifies the rank field input markup when used within a repeater field.
	 *
	 * @since 4.2.1
	 *
	 * @param string        $input       The field input markup.
	 * @param GF_Field      $field       The field object.
	 * @param array         $form        The form object.
	 * @param string|array  $field_value The field value.
	 * @param array         $entry       The entry object.
	 * @param int           $index       The repeater row index.
	 * @param bool          $is_template Indicates if the input is being generated for the repeater template.
	 *
	 * @return string
	 */
	public function get_repeater_sub_field_input( $input, $field, $form, $field_value, $entry, $index, $is_template ) {
		if ( $field->type !== 'survey' && $field->inputType !== 'rank' ) {
			return $input;
		}

		$html_processor = WP_HTML_Processor::create_fragment( $input );

		while ( $html_processor->next_tag() ) {
			// Update the <ul class="gsurvey-rank">
			if ( $html_processor->get_tag() === 'UL' && $html_processor->has_class( 'gsurvey-rank' ) ) {
				$id = $html_processor->get_attribute( 'id' );
				if ( $id && str_starts_with( $id, 'gsurvey-rank' ) ) {
					// Append repeater index (e.g. -0)
					$html_processor->set_attribute( 'id', "{$id}-{$index}" );
				}
			}

			// Update the hidden <input>
			if ( $html_processor->get_tag() === 'INPUT' && $html_processor->get_attribute( 'type' ) === 'hidden' ) {
				$id = $html_processor->get_attribute( 'id' );
				if ( $id && preg_match( '/^(gsurvey-rank-\d+-\d+)-hidden$/', $id, $m ) ) {
					// Insert index before -hidden
					$html_processor->set_attribute( 'id', "{$m[1]}-{$index}-hidden" );
				}
			}
		}

		return $html_processor->get_updated_html();
	}

	// # ENTRY RELATED --------------------------------------------------------------------------------------------------

	/**
	 * Format the entry value for when the field/input merge tag is processed. Not called for the {all_fields} merge tag.
	 *
	 * @param string|array $value The field value. Depending on the location the merge tag is being used the following functions may have already been applied to the value: esc_html, nl2br, and urlencode.
	 * @param string $input_id The field or input ID from the merge tag currently being processed.
	 * @param array $entry The Entry Object currently being processed.
	 * @param array $form The Form Object currently being processed.
	 * @param string $modifier The merge tag modifier. e.g. value
	 * @param string|array $raw_value The raw field value from before any formatting was applied to $value.
	 * @param bool $url_encode Indicates if the urlencode function may have been applied to the $value.
	 * @param bool $esc_html Indicates if the esc_html function may have been applied to the $value.
	 * @param string $format The format requested for the location the merge is being used. Possible values: html, text or url.
	 * @param bool $nl2br Indicates if the nl2br function may have been applied to the $value.
	 *
	 * @return string
	 */
	public function get_value_merge_tag( $value, $input_id, $entry, $form, $modifier, $raw_value, $url_encode, $esc_html, $format, $nl2br ) {

		return $this->get_value_entry_detail( $value, $entry, false, $format );
	}

	/**
	 * Format the entry value for display on the entries list page.
	 *
	 * @param string|array $value The field value.
	 * @param array $entry The Entry Object currently being processed.
	 * @param string $field_id The field or input ID currently being processed.
	 * @param array $columns The properties for the columns being displayed on the entry list page.
	 * @param array $form The Form Object currently being processed.
	 *
	 * @return string
	 */
	public function get_value_entry_list( $value, $entry, $field_id, $columns, $form ) {

		return $this->get_value_entry_detail( $value, $entry, false, 'text' );
	}

	/**
	 * Format the entry value for display on the entry detail page and for the {all_fields} merge tag.
	 *
	 * @since 3.0
	 * @since 4.2.3 Changed the second parameter $currency (string) to $entry (array).
	 *
	 * @param string|array $value    The field value.
	 * @param array        $entry    The entry.
	 * @param bool|false   $use_text When processing choice based fields should the choice text be returned instead of the value.
	 * @param string       $format   The format requested for the location the merge is being used. Possible values: html, text or url.
	 * @param string       $media    The location where the value will be displayed. Possible values: screen or email.
	 *
	 * @return string
	 */
	public function get_value_entry_detail( $value, $entry = array(), $use_text = false, $format = 'html', $media = 'screen' ) {
		$ordered_values = ! empty( $value ) ? explode( ',', $value ) : '';
		$new_value      = '';

		if ( is_array( $ordered_values ) ) {
			switch ( $format ) {
				case 'text' :
					$c = 1;
					foreach ( $ordered_values as &$ordered_value ) {
						$ordered_value = $c ++ . '. ' . RGFormsModel::get_choice_text( $this, $ordered_value );
					}
					$new_value = implode( ', ', $ordered_values );
					break;

				default :
					foreach ( $ordered_values as $ordered_value ) {
						$new_value .= sprintf( '<li>%s</li>', wp_kses_post( RGFormsModel::get_choice_text( $this, $ordered_value ) ) );
					}
					$new_value = sprintf( "<ol class='gsurvey-rank-entry'>%s</ol>", $new_value );
			}
		}

		return $new_value;
	}

	/**
	 * Format the entry value before it is used in entry exports and by framework add-ons using GFAddOn::get_field_value().
	 *
	 * @param array $entry The entry currently being processed.
	 * @param string $input_id The field or input ID.
	 * @param bool|false $use_text When processing choice based fields should the choice text be returned instead of the value.
	 * @param bool|false $is_csv Is the value going to be used in the .csv entries export?
	 *
	 * @return string
	 */
	public function get_value_export( $entry, $input_id = '', $use_text = false, $is_csv = false ) {
		if ( empty( $input_id ) ) {
			$input_id = $this->id;
		}

		return $this->get_value_entry_detail( rgar( $entry, $input_id ), $entry, false, 'text' );
	}

	/**
	 * Determines if this field will be processed by the state validation.
	 *
	 * @since 4.2.3
	 *
	 * @return bool
	 */
	public function is_state_validation_supported() {
		return method_exists( $this, 'is_state_valid' ) && parent::is_state_validation_supported();
	}

	/**
	 * Prepares the value that will be hashed on form display as part of the state.
	 *
	 * @since 4.2.3
	 *
	 * @param string|array $value The default value.
	 *
	 * @return null|array
	 */
	public function get_values_for_state_hash( $value ) {
		return array( $this->id => $this->get_choices_for_state_hash() );
    }

	/**
	 * Returns the value to use when the state is validated.
	 *
	 * @since 4.2.3
	 *
	 * @param string|array $value The submitted value.
	 *
	 * @return array
	 */
	public function get_value_for_state_validation( $value ) {
		return array( $this->id => explode( ',', $value ) );
	}

	/**
	 * Returns the validation message to be applied when the field has failed state validation.
	 *
	 * @since 4.2.3
	 *
	 * @return string
	 */
	public function get_state_validation_message() {
		return esc_html__( 'The value of this field has been reset to default because the submitted value does not match the expected value.', 'gravityforms' );
	}

}

GF_Fields::register( new GF_Field_Rank() );
