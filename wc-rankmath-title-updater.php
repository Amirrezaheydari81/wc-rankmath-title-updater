<?php
/**
 * Plugin Name: WooCommerce & Rank Math Title Updater
 * Description: Export WooCommerce product titles to CSV, preview edits, and bulk update product and Rank Math SEO titles.
 * Version: 2.2.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: wc-rankmath-title-updater
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WCRMTU_Plugin {
    const VERSION        = '2.2.0';
    const PAGE_SLUG      = 'wcrmtu';
    const PREVIEW_PREFIX = 'wcrmtu_preview_';
    const MAX_ROWS       = 2000;
    const MAX_FILE_SIZE  = 5 * 1024 * 1024;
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
        $seo    = isset( $_GET['seo'] ) ? absint( $_GET['seo'] ) : 0;
        $titles = isset( $_GET['titles'] ) ? absint( $_GET['titles'] ) : 0;
        ?>
        <div class="wrap wcrmtu-wrap" dir="rtl">
            <h1 class="wcrmtu-heading">بروزرسانی عنوان محصولات</h1>
            <p class="wcrmtu-subheading">مدیریت یک‌جای عنوان محصول و عنوان سئوی Rank Math با فایل CSV</p>
            <style>
                .wcrmtu-wrap{max-width:1120px}
                .wcrmtu-wrap *{box-sizing:border-box}
                .wcrmtu-heading{font-size:23px;font-weight:700;margin:22px 0 5px}
                .wcrmtu-subheading{color:#646970;margin:0 0 22px}
                .wcrmtu-panel{background:#fff;border:1px solid #e2e4e7;border-radius:10px;padding:22px;margin:16px 0;box-shadow:0 1px 2px rgba(0,0,0,.025)}
                .wcrmtu-panel h2{font-size:15px;margin:0 0 8px}
                .wcrmtu-help{color:#646970;line-height:1.9;margin:0 0 16px}
                .wcrmtu-step{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:7px;background:#f0f2f5;color:#30343b;font-size:13px;margin-left:8px}
                .wcrmtu-upload{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
                .wcrmtu-upload input[type=file]{max-width:100%;padding:8px;border:1px solid #dcdcde;border-radius:6px;background:#fafafa}
                .wcrmtu-wrap .button{min-height:36px;padding:5px 14px;border-radius:6px}
                .wcrmtu-wrap .button-primary{background:#2271b1;border-color:#2271b1}
                .wcrmtu-table-wrap{overflow:auto;border:1px solid #e2e4e7;border-radius:8px}
                .wcrmtu-table{width:100%;border-collapse:collapse;min-width:850px}
                .wcrmtu-table th,.wcrmtu-table td{padding:11px 12px;text-align:right;vertical-align:top;border-bottom:1px solid #edf0f2;line-height:1.8}
                .wcrmtu-table th{background:#f8f9fa;font-weight:600;white-space:nowrap}
                .wcrmtu-table tr:last-child td{border-bottom:0}
                .wcrmtu-new{color:#087443}
                .wcrmtu-error{color:#b32d2e}
                .wcrmtu-actions{display:flex;align-items:center;gap:12px;margin-top:18px}
                .wcrmtu-notes{margin:10px 0 0;padding-right:20px;color:#646970;line-height:2}
                .wcrmtu-meta{display:flex;gap:10px;flex-wrap:wrap;margin:14px 0 0}
                .wcrmtu-meta span{background:#f6f7f7;border-radius:6px;padding:6px 10px;font-size:12px;color:#50575e}
                .wcrmtu-wrap code{direction:ltr;unicode-bidi:embed}
                @media(max-width:782px){.wcrmtu-panel{padding:16px}.wcrmtu-upload{align-items:stretch;flex-direction:column}.wcrmtu-upload .button{width:max-content}}
            </style>

            <?php if ( 'success' === $status ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    عملیات تمام شد؛ <?php echo esc_html( $count ); ?> محصول پردازش شد.
                    عنوان محصول: <?php echo esc_html( $titles ); ?> مورد،
                    عنوان سئو: <?php echo esc_html( $seo ); ?> مورد.
                </p></div>
            <?php elseif ( 'error' === $status ) : ?>
                <div class="notice notice-error is-dismissible"><p>عملیات انجام نشد. فایل CSV، شناسه محصولات و ستون‌های عنوان را بررسی کنید.</p></div>
            <?php endif; ?>

            <section class="wcrmtu-panel">
                <h2><span class="wcrmtu-step">۱</span>دریافت فهرست محصولات</h2>
                <p class="wcrmtu-help">فایل CSV شامل شناسه محصول، عنوان فعلی محصول و عنوان فعلی Rank Math است. دو ستون عنوان جدید برای ویرایش خالی هستند.</p>
                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcrmtu_export' ), self::NONCE_EXPORT ) ); ?>">دانلود فایل CSV محصولات</a>
            </section>

            <section class="wcrmtu-panel">
                <h2><span class="wcrmtu-step">۲</span>بارگذاری فایل و بررسی</h2>
                <p class="wcrmtu-help">فقط ستون‌های <code>New Product Title</code> و <code>New Rank Math SEO Title</code> را ویرایش کنید. ستون <code>Product ID</code> باید بدون تغییر بماند.</p>
                <form class="wcrmtu-upload" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="wcrmtu_preview">
                    <?php wp_nonce_field( self::NONCE_PREVIEW ); ?>
                    <input type="file" name="wcrmtu_file" accept=".csv,text/csv" required>
                    <button type="submit" class="button button-primary">بررسی فایل و نمایش پیش‌نمایش</button>
                </form>
            </section>

            <?php
            if ( isset( $_GET['preview'] ) ) {
                $token = sanitize_text_field( wp_unslash( $_GET['preview'] ) );
                $this->render_preview( $token );
            }
            ?>

            <section class="wcrmtu-panel">
                <h2>راهنمای کوتاه</h2>
                <ul class="wcrmtu-notes">
                    <li>فرمت فایل باید CSV با کدگذاری UTF-8 باشد؛ فایل XLSX مستقیماً پشتیبانی نمی‌شود.</li>
                    <li>حداکثر <?php echo esc_html( number_format_i18n( self::MAX_ROWS ) ); ?> ردیف در هر بار بارگذاری پذیرفته می‌شود.</li>
                    <li>خالی بودن هر ستون عنوان جدید، عنوان فعلی همان بخش را حفظ می‌کند.</li>
                    <li>عنوان سئو در متای استاندارد Rank Math یعنی <code>rank_math_title</code> ذخیره و پس از ثبت، مجدداً بررسی می‌شود.</li>
                    <li>پیش از اجرای گروهی از دیتابیس نسخه پشتیبان تهیه کنید.</li>
                </ul>
            </section>
        </div>
        <?php
    }

    public function export_csv() {
        if ( ! $this->can_manage() ) {
            wp_die( 'دسترسی غیرمجاز', 403 );
        }
        check_admin_referer( self::NONCE_EXPORT );

        if ( ! function_exists( 'wc_get_products' ) ) {
            wp_die( 'ووکامرس فعال نیست.' );
        }

        do_action( 'litespeed_control_set_nocache', 'WCRMTU CSV export' );
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        while ( ob_get_level() > 0 ) {
            if ( ! @ob_end_clean() ) {
                break;
            }
        }
        if ( headers_sent( $sent_file, $sent_line ) ) {
            error_log( sprintf( 'WCRMTU: Headers already sent in %s on line %d.', $sent_file, $sent_line ) );
            wp_die( 'دانلود شروع نشد؛ خروجی دیگری پیش از فایل ارسال شده است. جزئیات در PHP error_log ثبت شد.' );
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
            error_log( 'WCRMTU: Could not open php://output.' );
            exit;
        }
        fwrite( $output, "\xEF\xBB\xBF" );
        fputcsv( $output, array( 'Product ID', 'Current Product Title', 'Current Rank Math SEO Title', 'New Product Title', 'New Rank Math SEO Title' ) );

        $page = 1;
        $per_page = 100;
        do {
            $result = wc_get_products( array(
                'status' => array( 'publish', 'private', 'draft', 'pending' ),
                'limit' => $per_page,
                'page' => $page,
                'return' => 'objects',
                'paginate' => true,
                'orderby' => 'ID',
                'order' => 'ASC',
            ) );
            if ( is_wp_error( $result ) || ! is_object( $result ) ) {
                error_log( 'WCRMTU: WooCommerce product query failed.' );
                break;
            }
            foreach ( (array) ( $result->products ?? array() ) as $product ) {
                if ( ! $product instanceof WC_Product ) {
                    continue;
                }
                fputcsv( $output, array(
                    $product->get_id(),
                    $this->csv_safe_text( $product->get_name() ),
                    $this->csv_safe_text( get_post_meta( $product->get_id(), 'rank_math_title', true ) ),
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
        if ( (int) $file['size'] > self::MAX_FILE_SIZE ) {
            wp_die( 'حجم فایل نباید بیشتر از ۵ مگابایت باشد.' );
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
            'rows' => $rows,
        ), 30 * MINUTE_IN_SECONDS );

        wp_safe_redirect( add_query_arg( array(
            'page' => self::PAGE_SLUG,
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
            if ( count( $rows ) > self::MAX_ROWS ) {
                fclose( $handle );
                return new WP_Error( 'wcrmtu_limit', 'تعداد ردیف‌ها بیشتر از حد مجاز است.' );
            }
        }
        fclose( $handle );
        return $rows;
    }

    private function detect_delimiter( $line ) {
        $candidates = array( ',', ';', "\t" );
        $best = ',';
        $best_score = -1;
        foreach ( $candidates as $delimiter ) {
            $fields = str_getcsv( trim( $line ), $delimiter );
            $score = count( $fields );
            if ( $score > $best_score ) {
                $best_score = $score;
                $best = $delimiter;
            }
        }
        return $best;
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
            } elseif ( in_array( $key, array( 'newproducttitle', 'newtitle', 'عنوانجدیدمحصول' ), true ) ) {
                $map['title'] = $index;
            } elseif ( in_array( $key, array( 'newrankmathseotitle', 'newrankmathtitle', 'newseotitle', 'rankmathseotitle', 'عنوانجدیدسئو' ), true ) ) {
                $map['seo'] = $index;
            }
        }
        if ( ! isset( $map['id'] ) ) {
            return new WP_Error( 'wcrmtu_id', 'ستون Product ID در فایل پیدا نشد.' );
        }
        if ( ! isset( $map['title'] ) && ! isset( $map['seo'] ) ) {
            return new WP_Error( 'wcrmtu_titles', 'ستون‌های عنوان جدید محصول یا عنوان جدید Rank Math پیدا نشدند.' );
        }
        return $map;
    }

    private function normalize_row( $data, $map ) {
        $raw_id = trim( (string) ( $data[ $map['id'] ] ?? '' ) );
        if ( '' === $raw_id || ! ctype_digit( $raw_id ) ) {
            return null;
        }
        $id = absint( $raw_id );
        if ( ! $id ) {
            return null;
        }
        $title = isset( $map['title'] ) ? trim( (string) ( $data[ $map['title'] ] ?? '' ) ) : '';
        $seo = isset( $map['seo'] ) ? trim( (string) ( $data[ $map['seo'] ] ?? '' ) ) : '';
        if ( '' === $title && '' === $seo ) {
            return null;
        }
        return array( 'id' => $id, 'title' => $title, 'seo' => $seo );
    }

    private function render_preview( $token ) {
        if ( ! preg_match( '/^[a-zA-Z0-9]{20,64}$/', $token ) ) {
            echo '<div class="notice notice-error"><p>شناسه پیش‌نمایش معتبر نیست.</p></div>';
            return;
        }
        $data = get_transient( self::PREVIEW_PREFIX . $token );
        if ( ! is_array( $data ) || empty( $data['user_id'] ) || (int) $data['user_id'] !== get_current_user_id() ) {
            echo '<div class="notice notice-error"><p>پیش‌نمایش منقضی شده یا معتبر نیست. فایل را دوباره بارگذاری کنید.</p></div>';
            return;
        }
        $rows = (array) $data['rows'];
        ?>
        <section class="wcrmtu-panel">
            <h2><span class="wcrmtu-step">۳</span>پیش‌نمایش تغییرات</h2>
            <div class="wcrmtu-meta"><span><?php echo esc_html( count( $rows ) ); ?> ردیف برای بررسی</span><span>تغییرات فقط پس از تأیید شما ثبت می‌شوند</span></div>
            <div class="wcrmtu-table-wrap" style="margin-top:16px">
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
                                <td><?php echo esc_html( get_post_meta( $row['id'], 'rank_math_title', true ) ); ?></td>
                                <td class="wcrmtu-new"><?php echo '' !== $row['seo'] ? esc_html( $row['seo'] ) : 'بدون تغییر'; ?></td>
                                <td>آماده بررسی</td>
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
                <button type="submit" class="button button-primary">تأیید و اعمال تغییرات</button>
            </form>
        </section>
        <?php
    }

    public function apply_updates() {
        if ( ! $this->can_manage() ) {
            wp_die( 'دسترسی غیرمجاز', 403 );
        }
        $token = isset( $_POST['preview_token'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_token'] ) ) : '';
        if ( ! preg_match( '/^[a-zA-Z0-9]{20,64}$/', $token ) ) {
            $this->redirect_error();
        }
        check_admin_referer( 'wcrmtu_apply_' . $token );

        $key = self::PREVIEW_PREFIX . $token;
        $data = get_transient( $key );
        if ( ! is_array( $data ) || empty( $data['user_id'] ) || (int) $data['user_id'] !== get_current_user_id() ) {
            $this->redirect_error();
        }

        $updated_products = 0;
        $updated_titles = 0;
        $updated_seo = 0;
        foreach ( (array) $data['rows'] as $row ) {
            $product_id = absint( $row['id'] ?? 0 );
            $product = $product_id ? wc_get_product( $product_id ) : false;
            if ( ! $product ) {
                continue;
            }

            $changed = false;
            if ( '' !== (string) ( $row['title'] ?? '' ) ) {
                $new_title = sanitize_text_field( $row['title'] );
                if ( $new_title !== $product->get_name() ) {
                    $product->set_name( $new_title );
                    $product->save();
                    clean_post_cache( $product_id );
                    $updated_titles++;
                    $changed = true;
                }
            }

            if ( '' !== (string) ( $row['seo'] ?? '' ) ) {
                $new_seo = sanitize_text_field( $row['seo'] );
                $current_seo = (string) get_post_meta( $product_id, 'rank_math_title', true );

                // Rank Math stores the custom SEO title in this post meta key.
                if ( $new_seo !== $current_seo ) {
                    update_post_meta( $product_id, 'rank_math_title', $new_seo );
                    wp_cache_delete( $product_id, 'post_meta' );
                    clean_post_cache( $product_id );
                    $saved_seo = (string) get_post_meta( $product_id, 'rank_math_title', true );
                    if ( $saved_seo === $new_seo ) {
                        $updated_seo++;
                        $changed = true;
                    } else {
                        error_log( sprintf( 'WCRMTU: Rank Math SEO title verification failed for product ID %d.', $product_id ) );
                    }
                } else {
                    // Count already-correct values as successfully handled, not failed writes.
                    $updated_seo++;
                }
            }

            if ( $changed ) {
                $updated_products++;
            }
        }

        delete_transient( $key );
        wp_safe_redirect( add_query_arg( array(
            'page' => self::PAGE_SLUG,
            'wcrmtu_status' => 'success',
            'count' => $updated_products,
            'titles' => $updated_titles,
            'seo' => $updated_seo,
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    private function redirect_error() {
        wp_safe_redirect( add_query_arg( array(
            'page' => self::PAGE_SLUG,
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
