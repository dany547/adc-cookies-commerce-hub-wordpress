<?php
/**
 * Markup helpers for the v3 admin components (docs/design/COMPONENTS.md §5).
 *
 * Contract:
 * - every method returns an escaped HTML string; nothing is echoed here;
 * - class names are the ones declared in assets/css/adc-hub-components.css;
 * - `$attrs` is an attribute map (array<string, string|bool>): `true` renders a
 *   boolean attribute, `false`/`null` omits it, strings are escaped with
 *   esc_attr(); attribute names are validated against the HTML name grammar;
 * - parameters documented as HTML (`$control_html`, `$rows_html`,
 *   `$kpis_html`, `$body_html`, `$footer_html`, `$actions_html` and table
 *   cells) are pre-escaped by the caller (usually a helper from this class) and
 *   are inserted untouched — never pass user input there;
 * - plain-text parameters are escaped with esc_html()/esc_attr()/esc_url();
 * - no inline styles, no colour literals: theming lives in the CSS files;
 * - text the helper owns is Romanian, so a migrated tab never re-declares it.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Static presentation helpers for the DESIGN-v3 admin components.
 */
final class ADC_Admin_UI
{
    /**
     * Button variants accepted by button()/button_loading().
     *
     * @var string[]
     */
    private const BUTTON_VARIANTS = array('primary', 'secondary', 'ghost', 'danger');

    /**
     * Input types accepted by field().
     *
     * @var string[]
     */
    private const FIELD_TYPES = array('text', 'password', 'email', 'url', 'number', 'textarea', 'select');

    /**
     * Notice variants accepted by notice().
     *
     * @var string[]
     */
    private const NOTICE_TYPES = array('info', 'success', 'warning', 'error', 'empty');

    /**
     * KPI variants accepted by kpi().
     *
     * @var string[]
     */
    private const KPI_STATES = array('ok', 'unavailable', 'unconfigured', 'error');

    /**
     * A button (or a link rendered as a button).
     *
     * @param string                     $label   Visible label (plain text).
     * @param 'primary'|'secondary'|'ghost'|'danger' $variant Visual variant; secondary is the default.
     * @param array<string, string|bool> $attrs   Extra attributes; `type` overrides the button type.
     * @param string|null                $href    Render an <a class="adc-btn"> instead of a <button>.
     * @return string Escaped HTML.
     */
    public static function button(string $label, string $variant = 'secondary', array $attrs = array(), ?string $href = null): string
    {
        $class = 'adc-btn' . self::button_variant_class($variant);
        $label_html = esc_html($label);

        if (null !== $href) {
            unset($attrs['href'], $attrs['type']);

            return '<a class="' . esc_attr($class) . '" href="' . esc_url($href) . '"'
                . self::attrs($attrs) . '>' . $label_html . '</a>';
        }

        $type = isset($attrs['type']) ? (string) $attrs['type'] : 'button';
        unset($attrs['type']);

        return '<button type="' . esc_attr($type) . '" class="' . esc_attr($class) . '"'
            . self::attrs($attrs) . '>' . $label_html . '</button>';
    }

    /**
     * Busy button: aria-busy, disabled, spinner plus the loading label.
     *
     * @param string                     $loading_label Already translated loading text ("Se salvează…").
     * @param 'primary'|'secondary'|'ghost'|'danger' $variant Visual variant; primary is the default.
     * @param array<string, string|bool> $attrs Extra attributes (may override disabled/aria-busy).
     * @return string Escaped HTML.
     */
    public static function button_loading(string $loading_label, string $variant = 'primary', array $attrs = array()): string
    {
        $class = 'adc-btn' . self::button_variant_class($variant);
        $attrs = array_merge(array('disabled' => true, 'aria-busy' => 'true'), $attrs);

        return '<button type="button" class="' . esc_attr($class) . '"' . self::attrs($attrs) . '>'
            . '<span class="adc-btn__spinner" aria-hidden="true"></span>'
            . esc_html($loading_label) . '</button>';
    }

    /**
     * Labelled form control (input, textarea or select) with help and error text.
     *
     * Error wiring follows the contract: the control points at both the help
     * and the error paragraph through aria-describedby and carries
     * aria-invalid="true" while an error is displayed.
     *
     * @param string                $id      Control id (also the base of the help/error ids).
     * @param string                $name    Control name attribute.
     * @param string                $label   Visible label (plain text).
     * @param string                $value   Current value (plain text, escaped here).
     * @param 'text'|'password'|'email'|'url'|'number'|'textarea'|'select' $type Control type; unknown values fall back to text.
     * @param string|null           $help    Help text below the control (plain text).
     * @param string|null           $error   Error text below the control (plain text).
     * @param array<string, string> $options value => label map for select controls.
     * @param array<string, string|bool> $attrs Extra control attributes.
     * @return string Escaped HTML.
     */
    public static function field(
        string $id,
        string $name,
        string $label,
        string $value = '',
        string $type = 'text',
        ?string $help = null,
        ?string $error = null,
        array $options = array(),
        array $attrs = array()
    ): string {
        $type = in_array($type, self::FIELD_TYPES, true) ? $type : 'text';

        $has_help = null !== $help && '' !== $help;
        $has_error = null !== $error && '' !== $error;

        $attrs = array_merge(array('id' => $id, 'name' => $name, 'class' => 'adc-field__control'), $attrs);

        $described_by = array();
        if ($has_help) {
            $described_by[] = $id . '-help';
        }
        if ($has_error) {
            $described_by[] = $id . '-err';
            $attrs['aria-invalid'] = 'true';
        }
        if (array() !== $described_by) {
            $attrs['aria-describedby'] = implode(' ', $described_by);
        }

        $control = match ($type) {
            'textarea' => '<textarea' . self::attrs($attrs) . '>' . esc_html($value) . '</textarea>',
            'select' => '<select' . self::attrs($attrs) . '>' . self::options($options, $value) . '</select>',
            default => '<input type="' . esc_attr($type) . '" value="' . esc_attr($value) . '"'
                . self::attrs($attrs) . '>',
        };

        $html = '<div class="adc-field">';
        $html .= '<label class="adc-field__label" for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        $html .= $control;
        if ($has_help) {
            $html .= '<p id="' . esc_attr($id . '-help') . '" class="adc-field__help">' . esc_html((string) $help) . '</p>';
        }
        if ($has_error) {
            $html .= '<p id="' . esc_attr($id . '-err') . '" class="adc-field__error">' . esc_html((string) $error) . '</p>';
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * Checkbox with its label inside the same <label> element.
     *
     * @param string                     $id      Control id.
     * @param string                     $name    Control name attribute.
     * @param string                     $label   Label text (plain text).
     * @param bool                       $checked Whether the box starts checked.
     * @param array<string, string|bool> $attrs   Extra attributes.
     * @return string Escaped HTML.
     */
    public static function checkbox(string $id, string $name, string $label, bool $checked = false, array $attrs = array()): string
    {
        $attrs = array_merge(
            array('id' => $id, 'name' => $name, 'value' => '1', 'checked' => $checked),
            $attrs
        );

        return '<label class="adc-check">'
            . '<input type="checkbox" class="adc-check__input"' . self::attrs($attrs) . '>'
            . '<span class="adc-check__label">' . esc_html($label) . '</span>'
            . '</label>';
    }

    /**
     * Switch control (`role="switch"` on a checkbox) with a visible label.
     *
     * @param string                     $id    Control id.
     * @param string                     $name  Control name attribute.
     * @param string                     $label Label text (plain text).
     * @param bool                       $on    Current state.
     * @param array<string, string|bool> $attrs Extra attributes.
     * @return string Escaped HTML.
     */
    public static function switch_control(string $id, string $name, string $label, bool $on, array $attrs = array()): string
    {
        $attrs = array_merge(
            array('id' => $id, 'name' => $name, 'value' => '1', 'checked' => $on),
            $attrs
        );

        return '<label class="adc-switch-wrap">'
            . '<input type="checkbox" role="switch" class="adc-switch"' . self::attrs($attrs) . '>'
            . '<span>' . esc_html($label) . '</span>'
            . '</label>';
    }

    /**
     * Segmented control (no arrow-key behaviour: plain buttons with aria-pressed).
     *
     * Without a name the buttons are `type="button"` (JS filter); with a name
     * they are `type="submit"` (no-JS form, e.g. the theme switcher).
     *
     * @param string                $aria_label Accessible group name (plain text).
     * @param array<string, string> $options    value => label.
     * @param string                $current    Currently pressed value.
     * @param string                $name       Optional submit name.
     * @param array<string, string|bool> $attrs Extra attributes on the group.
     * @return string Escaped HTML.
     */
    public static function segmented(string $aria_label, array $options, string $current, string $name = '', array $attrs = array()): string
    {
        $root_attrs = array_merge(array('role' => 'group', 'aria-label' => $aria_label), $attrs);

        $buttons = '';
        foreach ($options as $value => $label) {
            $value = (string) $value;
            $button_attrs = '' === $name
                ? array('type' => 'button')
                : array('type' => 'submit', 'name' => $name, 'value' => $value);
            $button_attrs['aria-pressed'] = $value === $current ? 'true' : 'false';

            $buttons .= '<button class="adc-segmented__option"' . self::attrs($button_attrs) . '>'
                . esc_html($label) . '</button>';
        }

        return '<div class="adc-segmented"' . self::attrs($root_attrs) . '>' . $buttons . '</div>';
    }

    /**
     * One settings row: title (+ description) on the left, control on the right.
     *
     * @param string      $title        Row title (plain text).
     * @param string      $control_html Pre-escaped control HTML (from the helpers above).
     * @param string|null $description  Optional one-line explanation (plain text).
     * @param bool        $stacked      Put a wide control below the title.
     * @param string      $id           Id for the title paragraph (controls reference it with aria-labelledby).
     * @return string Escaped HTML (<li class="adc-row">).
     */
    public static function settings_row(
        string $title,
        string $control_html,
        ?string $description = null,
        bool $stacked = false,
        string $id = ''
    ): string {
        $title_html = '<p class="adc-row__title"' . ('' !== $id ? ' id="' . esc_attr($id) . '"' : '') . '>'
            . esc_html($title) . '</p>';

        $desc_html = '';
        if (null !== $description && '' !== $description) {
            $desc_html = '<p class="adc-row__desc">' . esc_html($description) . '</p>';
        }

        return '<li class="' . esc_attr('adc-row' . ($stacked ? ' adc-row--stacked' : '')) . '">'
            . '<div class="adc-row__text">' . $title_html . $desc_html . '</div>'
            . '<div class="adc-row__control">' . $control_html . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-supplied, pre-escaped control markup.
            . '</li>';
    }

    /**
     * A settings section: heading (+ description) and its rows.
     *
     * @param string   $title       Section title (plain text).
     * @param string[] $rows_html   Pre-escaped rows (from settings_row()).
     * @param string|null $description Optional one-line description (plain text).
     * @param string   $id          Id used for the heading and aria-labelledby.
     * @return string Escaped HTML (<section class="adc-section">).
     */
    public static function section(string $title, array $rows_html, ?string $description = null, string $id = ''): string
    {
        $id_attr = '' !== $id ? ' id="' . esc_attr($id) . '"' : '';
        $labelled = '' !== $id ? ' aria-labelledby="' . esc_attr($id) . '"' : '';

        $desc_html = '';
        if (null !== $description && '' !== $description) {
            $desc_html = '<p class="adc-section__desc">' . esc_html($description) . '</p>';
        }

        return '<section class="adc-section"' . $labelled . '>'
            . '<div class="adc-section__head">'
            . '<h2 class="adc-section__title"' . $id_attr . '>' . esc_html($title) . '</h2>'
            . $desc_html
            . '</div>'
            . '<ul class="adc-rows" role="list">' . implode('', $rows_html) . '</ul>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-supplied, pre-escaped rows.
            . '</section>';
    }

    /**
     * One KPI.
     *
     * States (never mixed up):
     * - `ok`: the value as given; `null` renders the unavailable dash.
     * - `unavailable`: always "—" (`--unavailable`).
     * - `unconfigured`: "Neconectat" (`--unconfigured`).
     * - `error`: the value when provided, otherwise "Eșuat" (`--error`).
     * A confirmed `0` is a value like any other and keeps the plain variant.
     *
     * @param string      $label Visible label (plain text).
     * @param string|null $value Validated value; `null` means "no value".
     * @param string|null $unit  Unit/meaning shown next to the value (plain text).
     * @param string|null $meta  Period/source line (plain text).
     * @param 'ok'|'unavailable'|'unconfigured'|'error' $state KPI state.
     * @return string Escaped HTML (<li class="adc-stat">).
     */
    public static function kpi(
        string $label,
        ?string $value,
        ?string $unit = null,
        ?string $meta = null,
        string $state = 'ok'
    ): string {
        $state = in_array($state, self::KPI_STATES, true) ? $state : 'ok';
        $class = 'adc-stat' . ('ok' === $state ? '' : ' adc-stat--' . $state);

        $display = match ($state) {
            'unconfigured' => 'Neconectat',
            'unavailable' => '—',
            'error' => (null === $value || '' === $value) ? 'Eșuat' : $value,
            default => null === $value ? '—' : $value,
        };

        $unit_html = '';
        if ('ok' === $state && null !== $unit && '' !== $unit) {
            $unit_html = '<span class="adc-stat__unit">' . esc_html($unit) . '</span>';
        }

        $html = '<li class="' . esc_attr($class) . '">';
        $html .= '<p class="adc-stat__label">' . esc_html($label) . '</p>';
        $html .= '<p class="adc-stat__value">' . esc_html($display) . $unit_html . '</p>';
        if (null !== $meta && '' !== $meta) {
            $html .= '<p class="adc-stat__meta">' . esc_html($meta) . '</p>';
        }
        $html .= '</li>';

        return $html;
    }

    /**
     * A row of KPIs (the contract allows at most four).
     *
     * @param string[] $kpis_html Pre-escaped KPI items (from kpi()).
     * @return string Escaped HTML (<ul class="adc-stats">).
     */
    public static function kpi_row(array $kpis_html): string
    {
        $items = array_slice(array_values($kpis_html), 0, 4);

        return '<ul class="adc-stats" role="list">' . implode('', $items) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-supplied, pre-escaped KPI markup.
    }

    /**
     * Data table: first column is the row header, numbers are right-aligned.
     *
     * Columns: label plus optional `num` (numeric column), `sr_only` (screen
     * reader only heading, e.g. the actions column) and `actions` (actions
     * cell). Cells are pre-escaped HTML (escape plain text with esc_html()
     * before passing it in).
     *
     * @param array<int, array{label: string, num?: bool, sr_only?: bool, actions?: bool}> $columns Column definitions.
     * @param array<int, array<int, string>> $rows Pre-escaped cell HTML, one entry per column.
     * @param string|null $caption Optional caption (plain text).
     * @param string|null $empty_message Message shown in the body when there are no rows (plain text).
     * @return string Escaped HTML (<div class="adc-table-wrap">).
     */
    public static function table(array $columns, array $rows, ?string $caption = null, ?string $empty_message = null): string
    {
        $head = '';
        foreach ($columns as $column) {
            $label = esc_html((string) ($column['label'] ?? ''));
            if (!empty($column['sr_only'])) {
                $label = '<span class="adc-sr-only">' . $label . '</span>';
            }
            $class = !empty($column['num']) ? ' class="adc-table__num"' : '';
            $head .= '<th scope="col"' . $class . '>' . $label . '</th>';
        }

        $body = '';
        if (array() === $rows) {
            $body = self::table_empty_row(count($columns), $empty_message);
        } else {
            foreach ($rows as $cells) {
                $cells = array_values($cells);
                $row_html = '';
                foreach ($cells as $index => $cell) {
                    $column = $columns[$index] ?? array();
                    $class = self::table_cell_class($column);
                    $row_html .= 0 === $index
                        ? '<th scope="row"' . $class . '>' . $cell . '</th>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped cell HTML.
                        : '<td' . $class . '>' . $cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped cell HTML.
                }
                $body .= '<tr>' . $row_html . '</tr>';
            }
        }

        $caption_html = null !== $caption && '' !== $caption ? '<caption>' . esc_html($caption) . '</caption>' : '';

        return '<div class="adc-table-wrap">'
            . '<table class="adc-table">' . $caption_html
            . '<thead><tr>' . $head . '</tr></thead>'
            . '<tbody>' . $body . '</tbody>'
            . '</table>'
            . '</div>';
    }

    /**
     * A notice: what happened, what did not change, what to do.
     *
     * `error` is assertive (role="alert"), every other variant is polite
     * (role="status"). `info` is the unmodified base variant.
     *
     * @param 'info'|'success'|'warning'|'error'|'empty' $type Variant.
     * @param string      $body        Message body (plain text).
     * @param string|null $title       Optional title (plain text).
     * @param string      $actions_html Optional pre-escaped action markup.
     * @param string|null $ref         Optional support reference shown as `ref: …`.
     * @return string Escaped HTML.
     */
    public static function notice(
        string $type,
        string $body,
        ?string $title = null,
        string $actions_html = '',
        ?string $ref = null
    ): string {
        $type = in_array($type, self::NOTICE_TYPES, true) ? $type : 'info';
        $class = 'adc-notice' . ('info' === $type ? '' : ' adc-notice--' . $type);
        $role = 'error' === $type ? 'alert' : 'status';

        $html = '<div class="' . esc_attr($class) . '" role="' . esc_attr($role) . '">';
        if (null !== $title && '' !== $title) {
            $html .= '<p class="adc-notice__title">' . esc_html($title) . '</p>';
        }
        $html .= '<p class="adc-notice__body">' . esc_html($body);
        if (null !== $ref && '' !== $ref) {
            $html .= ' <span class="adc-notice__ref">ref: ' . esc_html($ref) . '</span>';
        }
        $html .= '</p>';
        if ('' !== $actions_html) {
            $html .= '<div class="adc-notice__actions">' . $actions_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-supplied, pre-escaped action markup.
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * Status pill: text is mandatory, colour only reinforces it.
     *
     * @param string                     $label State label (plain text).
     * @param 'on'|'off'|'warning'|'error' $tone Visual tone; `off` is the muted base style.
     * @return string Escaped HTML.
     */
    public static function state(string $label, string $tone = 'off'): string
    {
        $class = 'adc-state';
        if (in_array($tone, array('on', 'warning', 'error'), true)) {
            $class .= ' adc-state--' . $tone;
        }

        return '<span class="' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }

    /**
     * Modal shell (native <dialog>; open it with showModal()).
     *
     * Must be rendered inside the `.adc-hub` root so it inherits the theme.
     *
     * @param string $id          Title id (also used as aria-labelledby and data-adc-modal).
     * @param string $title       Modal title (plain text).
     * @param string $body_html   Pre-escaped body markup.
     * @param string $footer_html Pre-escaped footer buttons; the footer is omitted when empty.
     * @param string $close_label Close button label (plain text, Romanian by default).
     * @return string Escaped HTML.
     */
    public static function modal(
        string $id,
        string $title,
        string $body_html,
        string $footer_html = '',
        string $close_label = 'Închide'
    ): string {
        $html = '<dialog class="adc-modal" data-adc-modal="' . esc_attr($id) . '"'
            . ' aria-labelledby="' . esc_attr($id) . '" aria-modal="true">';
        $html .= '<div class="adc-modal__header">'
            . '<h2 class="adc-modal__title" id="' . esc_attr($id) . '">' . esc_html($title) . '</h2>'
            . '<button type="button" class="adc-btn adc-btn--ghost adc-modal__close">'
            . esc_html($close_label) . '</button>'
            . '</div>';
        $html .= '<div class="adc-modal__body">' . $body_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-supplied, pre-escaped body markup.
        if ('' !== $footer_html) {
            $html .= '<div class="adc-modal__footer">' . $footer_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-supplied, pre-escaped footer markup.
        }
        $html .= '</dialog>';

        return $html;
    }

    /**
     * Variant class suffix for a button.
     *
     * @param string $variant Requested variant.
     * @return string ' adc-btn--<variant>' or '' for the secondary default.
     */
    private static function button_variant_class(string $variant): string
    {
        if (!in_array($variant, self::BUTTON_VARIANTS, true) || 'secondary' === $variant) {
            return '';
        }

        return ' adc-btn--' . $variant;
    }

    /**
     * Render an attribute map as escaped HTML attributes.
     *
     * @param array<string, string|bool> $attrs Attribute map.
     * @return string Leading-space attributes, or '' when nothing is rendered.
     */
    private static function attrs(array $attrs): string
    {
        $html = '';

        foreach ($attrs as $name => $value) {
            if (!is_string($name) || 1 !== preg_match('/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/', $name)) {
                continue;
            }

            if (true === $value) {
                $html .= ' ' . $name;
                continue;
            }

            if (false === $value || null === $value) {
                continue;
            }

            $html .= ' ' . $name . '="' . esc_attr((string) $value) . '"';
        }

        return $html;
    }

    /**
     * Render <option> elements, marking the current value.
     *
     * @param array<string, string> $options value => label.
     * @param string                $current Current value.
     * @return string Escaped HTML.
     */
    private static function options(array $options, string $current): string
    {
        $html = '';

        foreach ($options as $value => $label) {
            $value = (string) $value;
            $html .= '<option value="' . esc_attr($value) . '"'
                . ($value === $current ? ' selected' : '') . '>'
                . esc_html($label) . '</option>';
        }

        return $html;
    }

    /**
     * Class attribute for one table cell.
     *
     * @param array{num?: bool, actions?: bool} $column Column definition.
     * @return string ' class="…"' or ''.
     */
    private static function table_cell_class(array $column): string
    {
        if (!empty($column['actions'])) {
            return ' class="adc-table__actions"';
        }

        return !empty($column['num']) ? ' class="adc-table__num"' : '';
    }

    /**
     * Single body row used when the table has no data.
     *
     * @param int         $column_count Number of columns to span.
     * @param string|null $message      Optional message (plain text).
     * @return string Escaped HTML.
     */
    private static function table_empty_row(int $column_count, ?string $message): string
    {
        $message = null !== $message && '' !== $message ? $message : 'Nu există date.';

        return '<tr><td colspan="' . esc_attr((string) max(1, $column_count)) . '">'
            . '<div class="adc-notice adc-notice--empty" role="status">'
            . '<p class="adc-notice__body">' . esc_html($message) . '</p>'
            . '</div></td></tr>';
    }
}
