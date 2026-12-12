<?php
/*
 * Copyright (c) 2006-2012 Oliver Seidel (email : oliver.seidel @ deliciousdays.com)
 * Copyright (c) 2014-2017 Bastian Germann
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

function cforms2_get_the_id($no) {
    if (isset($_POST['comment_post_ID' . $no]) && $_POST['comment_post_ID' . $no])
        return (int) $_POST['comment_post_ID' . $no];
    else
        return get_the_ID();

}

/** check time constraints */
function cforms2_check_time($no) {
    $t1f = $t2f = false;

    if (Cforms2\FormSettings::form($no)->getStartDateTime())
        $t1 = Cforms2\FormSettings::form($no)->getStartDateTime();
    else
        $t1f = true;

    if (Cforms2\FormSettings::form($no)->getEndDateTime())
        $t2 = Cforms2\FormSettings::form($no)->getEndDateTime();
    else
        $t2f = true;

    return ($t1f || $t1 <= current_time('timestamp')) && ($t2f || $t2 >= current_time('timestamp'));

}

/** sanitize label ID's */
function cforms2_sanitize_ids($t) {

    $t = strip_tags($t);
    $t = preg_replace('|%([a-fA-F0-9][a-fA-F0-9])|', '---$1---', $t);
    $t = str_replace('%', '', $t);
    $t = preg_replace('|---([a-fA-F0-9][a-fA-F0-9])---|', '%$1', $t);

    $t = remove_accents($t);
    if (wp_is_valid_utf8($t)) {
        $t = utf8_uri_encode($t, 200);
    }

    $t = preg_replace('/&.+?;/', '', $t); // kill entities
    $t = preg_replace('/\s+/', '-', $t);
    $t = preg_replace('|-+|', '-', $t);
    $t = preg_replace("|'|", '-', $t);
    $t = trim($t, '-');

    $t = str_replace('[', '', $t);
    $t = str_replace(']', '', $t);

    return $t;

}

/**
 * Escape a user-supplied field value for output in the form markup and
 * neutralise shortcode brackets.
 *
 * esc_attr() and esc_textarea() leave '[' and ']' untouched, so a value
 * supplied via the request (URL pre-fill or a re-submission) may contain
 * text such as "[some_shortcode attr=value]". The cforms2/form dynamic block
 * is inserted into the content by WP's do_blocks() before do_shortcode()
 * runs over it, so such text would be executed as a shortcode by the server.
 * Encoding the brackets as entities keeps the literal characters visible to
 * the visitor while breaking up any shortcode syntax before it can reach
 * do_shortcode().
 *
 * @param string $value Raw field value.
 * @param string $context 'attr' for value attributes, 'textarea' for
 *                        textarea element text.
 * @return string Escaped and bracket-neutralised value.
 */
function cforms2_esc_field_value($value, $context) {
    $escaped = $context === 'textarea' ? esc_textarea($value) : esc_attr($value);
    return str_replace(array('[', ']'), array('&#91;', '&#93;'), $escaped);

}

/** map data */
function cforms2_all_tracks($session) {
    $t = array();

    // clean up underscores
    foreach (array_keys($session) as $key) {
        if (strpos($key, 'cf_') === false)
            continue;
        foreach ($session[$key] as $k => $v) {
            $t[$key . '_' . $k] = $v;
        }
    }

    return $t;

}

function cforms2_format_email($track, $no) {
    $cformsSettings = get_option('cforms_settings');
    $customspace = (int) ($cformsSettings['form' . $no]['cforms' . $no . '_space'] > 0) ? $cformsSettings['form' . $no]['cforms' . $no . '_space'] : 30;

    $eol = "\r\n";
    $t = $h = '';

    foreach (array_keys($track) as $k) {

        $v = stripslashes($track[$k]);

        // Exclude empty fields?
        if ($v == '' && $cformsSettings['form' . $no]['cforms' . $no . '_emptyoff'])
            continue;

        if (preg_match('/\$\$\$/', $k))
            continue;

        if (strpos($k, 'cf_form') !== false && preg_match('/^cf_form\d*_(.+)/', $k, $r))
            $k = $r[1];

        if (strpos($k, '___') !== false && preg_match('/^(.+)___\d+/', $k, $r))
            $k = $r[1];

        // fieldsets
        if (strpos($k, 'FieldsetEnd') !== false) {
            $t .= $eol;
            $h .= '<tr><td colspan="2">&nbsp;</td></tr>' . $eol;
            continue;
        } elseif (strpos($k, 'Fieldset') !== false) {
            $space = '-';
            $n = (int) (((($customspace * 2) + 2) - strlen(strip_tags($v))) / 2);
            $n = ($n < 0) ? 0 : $n;
            if (strlen(strip_tags($v)) < (($customspace * 2) - 2))
                $space = str_repeat("-", $n);

            $t .= substr($eol . "$space" . stripslashes(strip_tags($v)) . "$space", 0, ($customspace * 2)) . $eol . $eol;
            $h .= '<tr><td ' . $cformsSettings['global']['cforms_style']['fs'] . ' colspan="2">' . $v . '</td></tr>' . $eol;
            continue;
        }

        // Upload fields?
        if (strpos($k, '[*') !== false) {
            $k = substr($k, 0, strpos($k, '[*'));
        }

        // HTML = TEXT (key, value)
        $hk = $k;
        $hv = htmlspecialchars($v);

        // checkboxes get a symbol for value
        if ($v == '(x)')
            $hv = "<strong>&#10004;</strong>";

        // CRs for textareas \r\n user input hardcoded!
        if (strpos($v, "\n") !== false) {
            $k = $eol . $k;
            $hv = str_replace("\r\n", "\n", $v);
            $hv = str_replace("\n", '<br />' . $eol, $hv);
            $v = $eol . $v . $eol;
        }

        // TEXT: spacing
        $space = '';
        if (strlen(stripslashes($k)) < $customspace) // don't count ->\"  sometimes adds more spaces?!?
            $space = str_repeat(" ", $customspace - strlen(stripslashes($k)));

        // create formdata block for email
        $t .= stripslashes(strip_tags($k)) . ': ' . $space . $v . $eol;
        $h .= '<tr><td ' . $cformsSettings['global']['cforms_style']['key_td'] . '>' . $hk . '</td><td ' . $cformsSettings['global']['cforms_style']['val_td'] . '>' . $hv . '</td></tr>' . $eol;
    }
    $r['text'] = $t;
    $r['html'] = '<div ' . $cformsSettings['global']['cforms_style']['admin'] . '><span ' . $cformsSettings['global']['cforms_style']['title'] . '>' . stripslashes(Cforms2\FormSettings::form($no)->name()) . '</span><table cellpadding="0" cellspacing="0" ' . $cformsSettings['global']['cforms_style']['table'] . '>' . stripslashes($h) . '</table></div>';
    return $r;

}

function cforms2_get_current_page() {

    $page = $_SERVER['REQUEST_URI'];

    $page = (trim($page) == '' || strpos($page, 'admin-ajax.php') !== false ) ? $_SERVER['HTTP_REFERER'] : trim($page); // for ajax
    return htmlspecialchars($page);

}

/** check for post custom fields in string */
function cforms2_check_post_vars($fv) {
    preg_match_all('/\\{([^\\{]+)\\}/', $fv, $fall);

    if (count($fall[1]) > 0) {

        $custArr = get_post_custom();
        foreach ($fall[1] as $fvar) {
            if (!empty($custArr[$fvar][0]))
                $fv = str_replace('{' . $fvar . '}', $custArr[$fvar][0], $fv);
        }
    }
    return $fv;

}

/** look for default/system variables */
function cforms2_check_default_vars($m, $no, $html = false) {

    $pid = cforms2_get_the_id($no);

    // cforms_pl used to be taken from the request. It is a hidden form field,
    // so an unauthenticated visitor could set it to arbitrary markup which
    // was then expanded into {Permalink}. Always derive the URL from the
    // post the form belongs to instead.
    $permalink = get_permalink($pid);

    $date = current_time(get_option('date_format'));

    $time = current_time(get_option('time_format'));
    $page = cforms2_get_current_page();

    $post = get_post($pid);
    if (!empty($post)) {
        $user = get_user_by('id', $post->post_author);
        $user_name = $user->display_name;
        $post_title = $post->post_title;
        $post_excerpt = $post->post_excerpt;
    } else {
        $user_name = $post_title = $post_excerpt = '';
    }

    $current_user = wp_get_current_user();

    $vars = array(
        '{PostID}' => $pid,
        '{Form Name}' => Cforms2\FormSettings::form($no)->name(),
        // {Page} is already HTML-escaped by cforms2_get_current_page().
        '{Page}' => $page,
        '{Date}' => $date,
        '{Author}' => $user_name,
        '{Time}' => $time,
        '{IP}' => cforms2_get_ip(),
        '{BLOGNAME}' => get_option('blogname'),
        '{CurUserID}' => $current_user->ID,
        '{CurUserName}' => $current_user->display_name,
        '{CurUserEmail}' => $current_user->user_email,
        '{CurUserFirstName}' => $current_user->user_firstname,
        '{CurUserLastName}' => $current_user->user_lastname,
        '{Permalink}' => $permalink,
        '{Title}' => $post_title,
        '{Excerpt}' => $post_excerpt,
    );

    if ($html) {
        // Encode everything except {Page}, which is already escaped, so that
        // these values cannot inject markup into messages or HTML emails.
        foreach ($vars as $key => $value) {
            if ($key !== '{Page}')
                $vars[$key] = esc_html($value);
        }
    }

    $m = str_replace(array_keys($vars), array_values($vars), $m);

    $m = preg_replace("/\r\n\./", "\n", $m);

    return $m;

}

/** look for custom variables */
function cforms2_check_cust_vars($m, $track, $html = false) {

    preg_match_all('/\\{([^\\{]+)\\}/', $m, $findall);
    if (count($findall[1]) > 0) {
        $allvars = array_keys($track);

        foreach ($findall[1] as $fvar) {

            $fTrackedVar = addslashes($fvar);

            // convert _fieldXYZ to actual label name tracked...
            if (strpos($fvar, '_field') !== false) {
                $fNo = substr($fvar, 6);
                if (!empty($allvars[$fNo]))
                    $fTrackedVar = $track['$$$' . $fNo]; // reset to actual label name and continue
            }

            // convert if alt [id:] used
            if (in_array('$$$' . $fTrackedVar, $allvars)) {
                if (!empty($track['$$$' . $fTrackedVar]))
                    $fTrackedVar = $track['$$$' . $fTrackedVar]; // reset to actual label name and continue
            }

            // check if label name is tracked...
            if (in_array($fTrackedVar, $allvars)) {

                $v = stripslashes($track[$fTrackedVar]);

                if ($html) {
                    // The tracked value is user input; encode it before it is
                    // placed into an HTML context (messages and HTML emails).
                    $v = esc_html($v);

                    // CRs for textareas \r\n user input hardcoded!
                    if (strpos($v, "\n") !== false)
                        $v = str_replace("\n", '<br />' . "\r\n", $v);
                }

                $m = str_replace('{' . $fvar . '}', $v, $m);
            }
        }
    }
    return $m;

}

/**
 * Returns the visitor's IP address as reported by the web server.
 *
 * Forwarding headers (X-Forwarded-For, Client-IP, ...) are sent by the client
 * and can be spoofed, so they are deliberately ignored here. Sites behind a
 * reverse proxy that need the original client address should have the proxy
 * set REMOTE_ADDR (or configure PHP-FPM/real_ip accordingly).
 */
function cforms2_get_ip() {
    if (empty($_SERVER['REMOTE_ADDR']))
        return '';

    $ip_addr = rest_is_ip_address($_SERVER['REMOTE_ADDR']);
    if ($ip_addr === false)
        return '';

    // Still reject reserved ranges, as the plugin did before.
    return filter_var($ip_addr, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) ? $ip_addr : '';

}

if (!function_exists('insert_cform')) {

    /**
     * API function: insert_cform
     * 
     * Inserts a cform anywhere you want. If you use the $customfields parameter, a dynamic form is generated.
     * 
     * A few things to note on dynamic forms:
     * 1. Dynamic forms only work in non-AJAX mode.
     * 2. Each dynamic form references and thus requires a base form defined in the cformsII form settings.
     *    All its settings will be used, except the form (&field) definition.
     * 3. Any of the form fields described in the plugin's HELP! section can be dynamically generated.
     * 
     * @param string $no The numeric ID of the form that you want to render. '' for the first form.
     * @param array $customfields The fields to be used for the dynamic form:
     * 
     *              $customfields['label'][n]      : field name;
     *              $customfields['type'][n]       : input field type;       default: 'textfield';
     *              $customfields['isreq'][n]      : bool;                   default: false;
     *              $customfields['isemail'][n]    : bool;                   default: false;
     *              $customfields['isclear'][n]    : bool;                   default: false;
     *              $customfields['isdisabled'][n] : bool;                   default: false;
     *              $customfields['isreadonly'][n] : bool;                   default: false;
     * 
     *              for each form n. n = 0,1,2... and input field type is one of the values returned
     *              by Fieldtype::get_id() and the overwriting methods in its subclasses.
     * 
     * @return void The form's HTML output will be printed. The output depends on the submission state.
     */
    function insert_cform($no = '', $customfields = array()) {

        if (!is_numeric($no))
            $no = cforms2_check_form_name($no);

        echo cforms2($no, $customfields);

    }

}
