<?php
/**
 * Plugin Name: WooCommerce & Rank Math Title Updater
 * Description: Export WooCommerce product titles to CSV, preview edits, and bulk update product and Rank Math SEO titles.
 * Version: 2.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: wc-rankmath-title-updater
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WCRMTU_Plugin {
    const VERSION        = '2.0.0';
    const PAGE_SLUG      = 'wcrmtu';
    const PREVIEW_PREFIX = 'wcrmtu_preview_';
    const MAX_ROWS       = 2000;
    const NONCE_EXPORT   = 'wcrmtu_export_csv';
    const NONCE_PREVIEW  = 'wcrmtu_preview_csv';

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_post_wcrmtu_export', array( $this, 'export_csv' ) );
        add_action( 'admin_post_wcrmtu_preview', array( $this, 'preview_upload' ) );
        add_action( 'admin_post_wcrmtu_apply', array( $this, 'apply_updates' ) );
    }

    public function register_menu() {
        add_submenu_page(
            'woocommerce',
            'بروزرسانی عنوان محصولات',
            'بروزرسانی عنوان‌ها',
            'manage_woocommerce',
            self::PAGE_SLUG,
            array( $this, 'render_admin_page' )
        );
    }

    private function can_manage() {
        return current_user_can( 'manage_woocommerce' );
    }

    public function render_admin_page() {
        if ( ! $this->can_manage() ) {
            wp_die( esc_html__( 'شما اجازه دسترسی به این صفحه را ندارید.', 'wc-rankmath-title-updater' ) );
        }

        $status = isset( $_GET['wcrmtu_status'] ) ? sanitize_key( wp_unslash( $_GET['wcrmtu_status'] ) ) : '';
        $count  = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
        ?>
        <div class="wrap" dir="rtl">
            <h1>بروزرسانی گروهی عنوان محصولات</h1>
            <style>
                .wcrmtu-panel{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin:18px 0;max-width:1100px}
                .wcrmtu-panel h2{margin-top:0}.wcrmtu-help{color:#646970;line-height:2}
                .wcrmtu-table-wrap{overflow:auto}.wcrmtu-table{width:100%;border-collapse:collapse;margin-top:12px}
                .wcrmtu-table th,.wcrmtu-table td{border:1px solid #dcdcde;padding:9px;text-align:right;vertical-align:top}
                .wcrmtu-table th{background:#f6f7f7;white-space:nowrap}.wcrmtu-new{color:#008a20}
                .wcrmtu-error{color:#b32d2e}.wcrmtu-actions{margin-top:18px}
            </style>

            <?php if ( 'success' === $status ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( '%d محصول بروزرسانی شد.', $count ) ); ?></p></div>
            <?php elseif ( 'error' === $status ) : ?>
                <div class="notice notice-error is-dismissible"><p>عملیات انجام نشد. فایل را بررسی و دوباره تلاش کنید.</p></div>
            <?php endif; ?>

            <section class="wcrmtu-panel">
                <h2>۱. دریافت فایل محصولات</h2>
                <p class="wcrmtu-help">فایل CSV شامل شناسه محصول، عنوان فعلی محصول، عنوان فعلی Rank Math و دو ستون خالی برای عنوان‌های جدید است. فایل مستقیماً به‌صورت دانلود ارسال می‌شود.</p>
                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcrmtu_export' ), self::NONCE_EXPORT ) ); ?>">دانلود خروجی محصولات (CSV)</a>
            </section>

            <section class="wcrmtu-panel">
                <h2>۲. بارگذاری فایل و پیش‌نمایش</h2>
                <p class="wcrmtu-help">فقط دو ستون <code>New Product Title</code> و <code>New Rank Math SEO Title</code> را ویرایش کنید. ستون شناسه را تغییر ندهید. فایل باید CSV با کدگذاری UTF-8 باشد.</p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="wcrmtu_preview">
                    <?php wp_nonce_field( self::NONCE_PREVIEW ); ?>
                    <input type="file" name="wcrmtu_file" accept=".csv,text/csv" required>
                    <?php submit_button( 'بررسی فایل و نمایش پیش‌نمایش', 'primary', 'submit', false ); ?>
                </form>
            </section>

            <?php
            if ( isset( $_GET['preview'] ) ) {
                $token = sanitize_text_field( wp_unslash( $_GET['preview'] ) );
                $this->render_preview( $token );
            }
            ?>

            <section class="wcrmtu-panel">
                <h2>نکات</h2>
                <ul style="list-style:disc;padding-right:22px;line-height:2">
                    <li>در هر بار بارگذاری حداکثر <?php echo esc_html( number_format_i18n( self::MAX_ROWS ) ); ?> ردیف پذیرفته می‌شود.</li>
                    <li>خالی بودن هر ستون عنوان جدید به معنی عدم تغییر همان عنوان است.</li>
                    <li>ردیف‌هایی که هر دو عنوان جدیدشان خالی باشد نادیده گرفته می‌شوند.</li>
                    <li>قبل از اجرای گروهی، از دیتابیس نسخه پشتیبان تهیه کنید.</li>
                </ul>
            </section>
        </div>
        <?php
    }

    /**
     * Send CSV as an attachment. This handler intentionally produces no HTML output.
     */
    public function export_csv() {
        if ( ! $this->can_manage() ) {
            wp_die( 'دسترسی غیرمجاز', 403 );
        }
        check_admin_referer( self::NONCE_EXPORT );

        if ( ! function_exists( 'wc_get_products' ) ) {
            wp_die( 'ووکامرس فعال نیست.' );
        }

        // Tell LiteSpeed not to cache this response. Admin-post requests should not be cached anyway.
        do_action( 'litespeed_control_set_nocache', 'WCRMTU CSV export' );
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }

        // A plugin/theme must not print anything before a file download.
        while ( ob_get_level() > 0 ) {
            if ( ! @ob_end_clean() ) {
                break;
            }
        }

        if ( headers_sent( $sent_file, $sent_line ) ) {
            error_log( sprintf( 'WCRMTU: Headers already sent in %s on line %d.', $sent_file, $sent_line ) );
            wp_die( 'دانلود شروع نشد؛ قبل از ارسال هدر فایل، خروجی دیگری تولید شده است. مسیر و شماره خط در error_log ثبت شد.' );
        }

        nocache_headers();
        $filename = 'woocommerce-products-' . gmdate( 'Y-m-d-H-i-s' ) . '.csv';
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Transfer-Encoding: binary' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        $output = fopen( 'php://output', 'w' );
        if ( false === $output ) {
            error_log( 'WCRMTU: Could not open php://output for CSV export.' );
            exit;
        }

        // UTF-8 BOM makes Persian text display correctly in desktop Excel.
        fwrite( $output, "\xEF\xBB\xBF" );
        fputcsv( $output, array(
            'Product ID',
            'Current Product Title',
            'Current Rank Math SEO Title',
            'New Product Title',
            'New Rank Math SEO Title',
        ) );

        $page     = 1;
        $per_page = 100;
        do {
            $result = wc_get_products( array(
                'status'   => array( 'publish', 'private', 'draft', 'pending' ),
                'limit'    => $per_page,
                'page'     => $page,
                'return'   => 'objects',
                'paginate' => true,
                'orderby'  => 'ID',
                'order'    => 'ASC',
            ) );

            if ( is_wp_error( $result ) || ! is_object( $result ) ) {
                error_log( 'WCRMTU: WooCommerce product query failed during CSV export.' );
                break;
            }

            foreach ( (array) ( $result->products ?? array() ) as $product ) {
                if ( ! $product instanceof WC_Product ) {
                    continue;
                }
                fputcsv( $output, array(
                    $product->get_id(),
                    $this->csv_safe_text( $product->get_name() ),
                    $this->csv_safe_text( get_post_meta( $product->get_id(), '_rank_math_title', true ) ),
                    '',
                    '',
                ) );
            }

            $total_pages = absint( $result->max_num_pages ?? 0 );
            $page++;
        } while ( $page <= $total_pages );

        fclose( $output );
        exit;
    }

    /** Prefix formula-like strings to prevent spreadsheet formula execution. */
    private function csv_safe_text( $value ) {
        $value = (string) $value;
        if ( '' !== $value && preg_match( '/^[\s\x00-\x1F]*[=+@]/u', $value ) ) {
            return "'" . $value;
        }
        return $value;
    }

    public function preview_upload() {
        if ( ! $this->can_manage() ) {
            wp_die( 'دسترسی غیرمجاز', 403 );
        }
        check_admin_referer( self::NONCE_PREVIEW );

        if ( empty( $_FILES['wcrmtu_file'] ) || ! isset( $_FILES['wcrmtu_file']['tmp_name'] ) ) {
            $this->redirect_error();
        }
        $file = $_FILES['wcrmtu_file'];
        if ( ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
            $this->redirect_error();
        }
        $extension = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
        if ( 'csv' !== $extension ) {
            wp_die( 'فقط فایل CSV با کدگذاری UTF-8 پشتیبانی می‌شود.' );
        }

        $rows = $this->parse_csv( $file['tmp_name'] );
        if ( is_wp_error( $rows ) ) {
            wp_die( esc_html( $rows->get_error_message() ) );
        }
        if ( empty( $rows ) ) {
            wp_die( 'هیچ ردیف قابل پردازشی در فایل پیدا نشد.' );
        }
        if ( count( $rows ) > self::MAX_ROWS ) {
            wp_die( 'تعداد ردیف‌ها بیشتر از حد مجاز است.' );
        }

        $token = wp_generate_password( 32, false, false );
        set_transient( self::PREVIEW_PREFIX . $token, array(
            'user_id' => get_current_user_id(),
            'rows'    => $rows,
        ), 30 * MINUTE_IN_SECONDS );

        wp_safe_redirect( add_query_arg( array(
            'page'    => self::PAGE_SLUG,
            'preview' => rawurlencode( $token ),
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    private function parse_csv( $path ) {
        $handle = fopen( $path, 'r' );
        if ( false === $handle ) {
            return new WP_Error( 'wcrmtu_file', 'فایل CSV قابل خواندن نیست.' );
        }

        $first_line = fgets( $handle );
        if ( false === $first_line ) {
            fclose( $handle );
            return new WP_Error( 'wcrmtu_empty', 'فایل خالی است.' );
        }
        $delimiter = $this->detect_delimiter( $first_line );
        rewind( $handle );
        $headers = fgetcsv( $handle, 0, $delimiter );
        if ( ! is_array( $headers ) ) {
            fclose( $handle );
            return new WP_Error( 'wcrmtu_header', 'سطر عنوان ستون‌ها معتبر نیست.' );
        }

        $map = $this->map_headers( $headers );
        if ( is_wp_error( $map ) ) {
            fclose( $handle );
            return $map;
        }

        $rows = array();
        $seen = array();
        while ( ( $data = fgetcsv( $handle, 0, $delimiter ) ) !== false ) {
            if ( count( $rows ) >= self::MAX_ROWS + 1 ) {
                break;
            }
            $row = $this->normalize_row( $data, $map );
            if ( null === $row ) {
                continue;
            }
            if ( isset( $seen[ $row['id'] ] ) ) {
                fclose( $handle );
                return new WP_Error( 'wcrmtu_duplicate', 'شناسه محصول تکراری در فایل وجود دارد: ' . $row['id'] );
            }
            $seen[ $row['id'] ] = true;
            $rows[] = $row;
        }
        fclose( $handle );
        return $rows;
    }

    private function detect_delimiter( $line ) {
        $counts = array(
            ','  => substr_count( $line, ',' ),
            ';'  => substr_count( $line, ';' ),
            "\t" => substr_count( $line, "\t" ),
        );
        arsort( $counts );
        return (string) key( $counts );
    }

    private function normalize_header( $value ) {
        $value = (string) $value;
        $value = preg_replace( '/^\xEF\xBB\xBF/', '', $value );
        $value = str_replace( array( 'ي', 'ك', '‌', '​', ' ' ), array( 'ی', 'ک', '', '', '' ), $value );
        $value = strtolower( trim( $value ) );
        return preg_replace( '/[^a-z0-9آ-ی]/u', '', $value );
    }

    private function map_headers( $headers ) {
        $map = array();
        foreach ( $headers as $index => $header ) {
            $key = $this->normalize_header( $header );
            if ( in_array( $key, array( 'productid', 'id', 'شناسه', 'شناسهمحصول' ), true ) ) {
                $map['id'] = $index;
            }
            if ( in_array( $key, array( 'newproducttitle', 'عنوانجدیدمحصول' ), true ) ) {
                $map['title'] = $index;
            }
            if ( in_array( $key, array( 'newrankmathseotitle', 'newseotitle', 'عنوانجدیدسئو' ), true ) ) {
                $map['seo'] = $index;
            }
        }
        if ( ! isset( $map['id'] ) ) {
            return new WP_Error( 'wcrmtu_id', 'ستون Product ID در فایل پیدا نشد.' );
        }
        if ( ! isset( $map['title'] ) && ! isset( $map['seo'] ) ) {
            return new WP_Error( 'wcrmtu_titles', 'ستون‌های New Product Title یا New Rank Math SEO Title پیدا نشدند.' );
        }
        return $map;
    }

    private function normalize_row( $data, $map ) {
        $raw_id = isset( $map['id'] ) ? trim( (string) ( $data[ $map['id'] ] ?? '' ) ) : '';
        if ( '' === $raw_id || ! ctype_digit( $raw_id ) ) {
            return null;
        }
        $id = absint( $raw_id );
        $title = isset( $map['title'] ) ? trim( (string) ( $data[ $map['title'] ] ?? '' ) ) : '';
        $seo   = isset( $map['seo'] ) ? trim( (string) ( $data[ $map['seo'] ] ?? '' ) ) : '';
        if ( '' === $title && '' === $seo ) {
            return null;
        }
        return array( 'id' => $id, 'title' => $title, 'seo' => $seo );
    }

    private function render_preview( $token ) {
        $data = get_transient( self::PREVIEW_PREFIX . $token );
        if ( ! is_array( $data ) || empty( $data['user_id'] ) || (int) $data['user_id'] !== get_current_user_id() ) {
            echo '<div class="notice notice-error"><p>پیش‌نمایش منقضی شده یا معتبر نیست. فایل را دوباره بارگذاری کنید.</p></div>';
            return;
        }
        $rows = (array) $data['rows'];
        ?>
        <section class="wcrmtu-panel">
            <h2>۳. پیش‌نمایش تغییرات (<?php echo esc_html( count( $rows ) ); ?> ردیف)</h2>
            <div class="wcrmtu-table-wrap">
                <table class="wcrmtu-table">
                    <thead><tr><th>شناسه</th><th>عنوان فعلی محصول</th><th>عنوان جدید محصول</th><th>عنوان فعلی سئو</th><th>عنوان جدید سئو</th><th>وضعیت</th></tr></thead>
                    <tbody>
                    <?php foreach ( $rows as $row ) :
                        $product = wc_get_product( $row['id'] ); ?>
                        <tr>
                            <td><?php echo esc_html( $row['id'] ); ?></td>
                            <?php if ( ! $product ) : ?>
                                <td colspan="4">—</td><td class="wcrmtu-error">محصول پیدا نشد</td>
                            <?php else : ?>
                                <td><?php echo esc_html( $product->get_name() ); ?></td>
                                <td class="wcrmtu-new"><?php echo '' !== $row['title'] ? esc_html( $row['title'] ) : 'بدون تغییر'; ?></td>
                                <td><?php echo esc_html( get_post_meta( $row['id'], '_rank_math_title', true ) ); ?></td>
                                <td class="wcrmtu-new"><?php echo '' !== $row['seo'] ? esc_html( $row['seo'] ) : 'بدون تغییر'; ?></td>
                                <td>آماده بروزرسانی</td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <form class="wcrmtu-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('از اعمال تغییرات مطمئن هستید؟');">
                <input type="hidden" name="action" value="wcrmtu_apply">
                <input type="hidden" name="preview_token" value="<?php echo esc_attr( $token ); ?>">
                <?php wp_nonce_field( 'wcrmtu_apply_' . $token ); ?>
                <?php submit_button( 'تأیید و اعمال تغییرات', 'primary', 'submit', false ); ?>
            </form>
        </section>
        <?php
    }

    public function apply_updates() {
        if ( ! $this->can_manage() ) {
            wp_die( 'دسترسی غیرمجاز', 403 );
        }
        $token = isset( $_POST['preview_token'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_token'] ) ) : '';
        if ( '' === $token ) {
            $this->redirect_error();
        }
        check_admin_referer( 'wcrmtu_apply_' . $token );

        $key  = self::PREVIEW_PREFIX . $token;
        $data = get_transient( $key );
        if ( ! is_array( $data ) || empty( $data['user_id'] ) || (int) $data['user_id'] !== get_current_user_id() ) {
            $this->redirect_error();
        }

        $updated = 0;
        foreach ( (array) $data['rows'] as $row ) {
            $product = wc_get_product( absint( $row['id'] ) );
            if ( ! $product ) {
                continue;
            }
            $changed = false;
            if ( '' !== $row['title'] ) {
                $product->set_name( sanitize_text_field( $row['title'] ) );
                $product->save();
                $changed = true;
            }
            if ( '' !== $row['seo'] ) {
                update_post_meta( $product->get_id(), '_rank_math_title', sanitize_text_field( $row['seo'] ) );
                $changed = true;
            }
            if ( $changed ) {
                $updated++;
            }
        }

        delete_transient( $key );
        wp_safe_redirect( add_query_arg( array(
            'page'          => self::PAGE_SLUG,
            'wcrmtu_status' => 'success',
            'count'         => $updated,
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    private function redirect_error() {
        wp_safe_redirect( add_query_arg( array(
            'page'          => self::PAGE_SLUG,
            'wcrmtu_status' => 'error',
        ), admin_url( 'admin.php' ) ) );
        exit;
    }
}

add_action( 'plugins_loaded', static function () {
    if ( class_exists( 'WooCommerce' ) ) {
        new WCRMTU_Plugin();
    } else {
        add_action( 'admin_notices', static function () {
            if ( current_user_can( 'activate_plugins' ) ) {
                echo '<div class="notice notice-warning"><p>افزونه Title Updater برای کار کردن به ووکامرس نیاز دارد.</p></div>';
            }
        } );
    }
} );
