<?php
/**
 * Plugin Name: Descuento Cantidad y Envíos Dinámicos (V3.7.0)
 * Description: Gestión de descuentos y envíos dinámicos por ciudad para WooCommerce.
 * Version: 3.7.0
 * Author: mistermedios.com
 */

if (!defined('ABSPATH')) exit;

if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) return;

class WC_Cantidad_Descuentos_Configurable {

    private $opciones;

    public function __construct() {
        $this->opciones = get_option('wc_cantidad_descuentos_config');
        
        if (false === $this->opciones) {
            $this->opciones = array(
                'rangos' => array(
                    array('min' => 2, 'max' => 4, 'descuento' => 7),
                    array('min' => 5, 'max' => 9, 'descuento' => 10),
                    array('min' => 10, 'max' => 9999, 'descuento' => 15)
                )
            );
            update_option('wc_cantidad_descuentos_config', $this->opciones);
        }

        add_action('admin_menu', array($this, 'agregar_menu_admin'));
        add_action('admin_init', array($this, 'registrar_opciones'));
        add_action('woocommerce_before_add_to_cart_button', array($this, 'mostrar_tabla_descuentos'), 25);
        add_action('woocommerce_cart_calculate_fees', array($this, 'aplicar_descuento_por_cantidad'));
        add_filter('woocommerce_cart_item_price', array($this, 'mostrar_precio_comparativo_carrito'), 10, 3);
        add_filter('woocommerce_cart_item_subtotal', array($this, 'mostrar_subtotal_comparativo_carrito'), 10, 3);
        
        // Limpiar subtotal del mini-cart
        add_action('init', array($this, 'limpiar_subtotal_mini_carrito'));
        
        add_filter('woocommerce_package_rates', array($this, 'definir_metodos_envio_colombia'), 100, 2);
        add_filter('woocommerce_cart_shipping_method_full_label', array($this, 'personalizar_etiqueta_envio'), 9999, 2);
        
        add_action('wp_head', array($this, 'inyectar_css_limpieza'), 9999);
        add_action('wp_footer', array($this, 'inyectar_script_limpieza'), 9999);
    }

    public function limpiar_subtotal_mini_carrito() {
        remove_action('woocommerce_widget_shopping_cart_total', 'woocommerce_widget_shopping_cart_subtotal', 10);
        add_action('woocommerce_widget_shopping_cart_total', array($this, 'mostrar_subtotal_mini_carrito'));
    }

    public function definir_metodos_envio_colombia($rates, $package) {
        $city = isset($package['destination']['city']) ? $package['destination']['city'] : '';
        $city_normalized = $this->normalizar_texto($city);
        
        $new_rates = array();

        if ($city_normalized === 'tunja') {
            $tunja = new WC_Shipping_Rate();
            $tunja->set_id('envio_tunja');
            $tunja->set_method_id('flat_rate');
            $tunja->set_label('Tunja');
            $tunja->set_cost(7000);
            $new_rates['envio_tunja'] = $tunja;

        } elseif ($city_normalized === 'bogota') {
            $bogota = new WC_Shipping_Rate();
            $bogota->set_id('envio_bogota');
            $bogota->set_method_id('flat_rate');
            $bogota->set_label('Bogotá');
            $bogota->set_cost(10000);
            $new_rates['envio_bogota'] = $bogota;

        } else {
            $otras = new WC_Shipping_Rate();
            $otras->set_id('envio_otras_ciudades');
            $otras->set_method_id('flat_rate');
            $otras->set_label('Otras ciudades por Interrapidísimo');
            $otras->set_cost(0); 
            $new_rates['envio_otras_ciudades'] = $otras;
        }

        return $new_rates;
    }

    private function normalizar_texto($texto) {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        $buscar  = array('á', 'é', 'í', 'ó', 'ú', 'ñ');
        $reemplazar = array('a', 'e', 'i', 'o', 'u', 'n');
        $texto = str_replace($buscar, $reemplazar, $texto);
        return $texto;
    }

    public function personalizar_etiqueta_envio($label, $method) {
        if ($method->id === 'envio_otras_ciudades' || (float)$method->cost === 0.0) {
            return $method->get_label() . ': Cancela el flete al recibir';
        }
        return $label;
    }

    public function inyectar_css_limpieza() {
        ?>
        <style>
            .woocommerce-mini-cart__total.total:not(.custom-subtotal) {
                display: none !important;
            }
            
            .woocommerce-cart .wp-block-woocommerce-product-collection[data-collection="woocommerce/product-collection/cross-sells"],
            .woocommerce-cart .wp-block-woocommerce-product-collection h2.wp-block-heading {
                display: none !important;
            }

            .wc-block-components-totals-item__value, 
            .wc-block-checkout__shipping-option__price,
            .woocommerce-shipping-totals td,
            .wc-block-checkout__shipping-option--free {
                font-weight: normal !important;
                text-transform: none !important;
            }
            .wc-block-checkout__shipping-option--free { display: none !important; }

            .wc-block-cart__submit-button,
            .wc-block-components-button.contained {
                background-color: var(--wostify-primary-color, #111) !important;
                color: #ffffff !important;
                border-radius: 0 !important;
                padding: 15px 35px !important;
                font-size: 16px !important;
                font-weight: 600 !important;
                text-transform: uppercase !important;
                border: none !important;
                width: 100% !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                transition: all 0.3s ease !important;
                letter-spacing: 1px !important;
            }

            .wc-block-cart__submit-button:hover,
            .wc-block-components-button.contained:hover {
                background-color: var(--wostify-primary-hover-color, #333) !important;
                opacity: 0.9 !important;
            }
        </style>
        <?php
    }

    public function inyectar_script_limpieza() {
        ?>
        <script>
        (function() {
            const fraseReemplazo = 'Cancela el flete al recibir';
            
            const limpiarTextosWC = () => {
                const etiquetas = ['.wc-block-components-totals-item__label', '.wc-block-components-totals-footer__label', '.order-total th', '.cart-subtotal th', '.wc-block-mini-cart__footer-subtotal-label', '.wc-block-components-order-summary__total-label'];
                document.querySelectorAll(etiquetas.join(',')).forEach(el => {
                    const txt = el.textContent.trim();
                    if (txt === 'Subtotal' || txt === 'Total estimado' || txt === 'Total') el.textContent = 'Total productos';
                });

                document.querySelectorAll('.wc-block-checkout__shipping-option').forEach(el => {
                    const textoContenido = el.textContent;
                    if (textoContenido.includes('Interrapidísimo') || textoContenido.toLowerCase().includes('gratis')) {
                        const priceEl = el.querySelector('.wc-block-checkout__shipping-option__price');
                        if (priceEl) priceEl.textContent = fraseReemplazo;
                    }
                });

                document.querySelectorAll('.wc-block-components-totals-item__value').forEach(el => {
                    const contenido = el.textContent.toLowerCase();
                    if (contenido.includes('gratis') || contenido.includes('0,00') || contenido.includes('$0')) {
                        el.textContent = fraseReemplazo;
                    }
                });
            };

            const observer = new MutationObserver(limpiarTextosWC);
            observer.observe(document.body, { childList: true, subtree: true });
            window.addEventListener('load', limpiarTextosWC);

            const eliminarTextoEspanol = () => {
                document.querySelectorAll('.wc-block-formatted-money-amount.wc-block-components-formatted-money-amount').forEach(el => {
                    if (el.textContent.trim() === '$ 10.000') el.remove();
                });
            };
            observer.observe(document.body, { childList: true, subtree: true });
            window.addEventListener('load', eliminarTextoEspanol);
        })();
        </script>
        <?php
    }

    public function aplicar_descuento_por_cantidad($cart) {
        if (is_admin() && !defined('DOING_AJAX')) return;
        $descuento_total = 0; 
        $productos_por_sku = array();
        
        foreach ($cart->get_cart_contents() as $item) {
            $product = $item['data']; 
            $sku = $product->get_sku();
            $key = !empty($sku) ? $sku : 'no_sku_' . $item['product_id'];
            
            if (!isset($productos_por_sku[$key])) {
                $productos_por_sku[$key] = array('qty' => 0, 'subtotal' => 0);
            }
            
            $productos_por_sku[$key]['qty'] += $item['quantity'];
            $productos_por_sku[$key]['subtotal'] += $item['line_subtotal'];
        }
        
        foreach ($productos_por_sku as $data) {
            $porc = $this->obtener_porcentaje_descuento($data['qty']);
            if ($porc > 0) {
                $descuento_total += ($data['subtotal'] * ($porc / 100));
            }
        }
        
        if ($descuento_total > 0) {
            $cart->add_fee(__('Descuento por volumen', 'woodescuentos'), -$descuento_total);
        }
    }

    public function obtener_porcentaje_descuento($cantidad) {
        foreach ($this->opciones['rangos'] as $rango) {
            if ($cantidad >= $rango['min'] && $cantidad <= $rango['max']) {
                return $rango['descuento'];
            }
        }
        return 0;
    }

    public function mostrar_tabla_descuentos() {
        global $product; 
        if (!$product) return;
        
        $precio = $product->get_price();
        echo '<div class="wc-cantidad-descuentos" style="margin: 15px 0; padding: 10px; border: 1px solid #eee; border-radius: 5px;"><p style="margin-bottom: 5px; font-weight: bold;">Descuentos por volumen:</p><table style="width:100%; font-size: 13px;">';
        
        foreach ($this->opciones['rangos'] as $rango) {
            $p_desc = $precio * (1 - $rango['descuento']/100);
            echo '<tr><td>De ' . $rango['min'] . ' a ' . $rango['max'] . ' unidades</td><td style="text-align:right;"><strong>' . $rango['descuento'] . '% dto.</strong> (' . wc_price($p_desc) . ')</td></tr>';
        }
        
        echo '</table></div>';
    }

    public function mostrar_precio_comparativo_carrito($price_html, $cart_item, $cart_item_key) {
        $product = $cart_item['data']; 
        $qty_sku = $this->get_qty_by_sku($product); 
        $porc = $this->obtener_porcentaje_descuento($qty_sku);
        
        if ($porc > 0) {
            return '<del>' . wc_price($product->get_price()) . '</del> ' . wc_price($product->get_price() * (1 - $porc/100));
        }
        return $price_html;
    }

    public function mostrar_subtotal_comparativo_carrito($subtotal_html, $cart_item, $cart_item_key) {
        $product = $cart_item['data']; 
        $qty_sku = $this->get_qty_by_sku($product); 
        $porc = $this->obtener_porcentaje_descuento($qty_sku);
        
        if ($porc > 0) {
            return '<del>' . wc_price($cart_item['line_subtotal']) . '</del> ' . wc_price($cart_item['line_subtotal'] * (1 - $porc/100));
        }
        return $subtotal_html;
    }

    private function get_qty_by_sku($product) {
        $sku = $product->get_sku(); 
        $target_key = !empty($sku) ? $sku : 'no_sku_' . $product->get_id(); 
        $total_qty = 0;
        
        foreach (WC()->cart->get_cart() as $item) {
            $i_sku = $item['data']->get_sku(); 
            $i_key = !empty($i_sku) ? $i_sku : 'no_sku_' . $item['product_id'];
            if ($i_key === $target_key) {
                $total_qty += $item['quantity'];
            }
        }
        return $total_qty;
    }

    public function mostrar_subtotal_mini_carrito() {
        if (!WC()->cart) return;
        
        $subtotal = WC()->cart->get_subtotal();
        $descuento_total = 0;
        $cart_items = WC()->cart->get_cart();
        
        foreach ($cart_items as $cart_item_key => $cart_item) {
            $product = $cart_item['data'];
            $qty = $this->get_qty_by_sku($product);
            $porc = $this->obtener_porcentaje_descuento($qty);
            
            if ($porc > 0) {
                $descuento_total += $cart_item['line_subtotal'] * ($porc / 100);
            }
        }
        
        echo '<p class="woocommerce-mini-cart__total total custom-subtotal">';
        echo '<strong>Subtotal:</strong> ';
        
        if ($descuento_total > 0) {
            echo '<del style="opacity:0.5; margin-right: 8px;">' . wc_price($subtotal) . '</del> ';
            echo '<span style="color: #d00;">' . wc_price($subtotal - $descuento_total) . '</span>';
        } else {
            echo wc_price($subtotal);
        }
        echo '</p>';
    }

    public function agregar_menu_admin() { 
        add_submenu_page('woocommerce', 'WooDescuentos', 'WooDescuentos', 'manage_options', 'wc-cantidad-descuentos', array($this, 'mostrar_pagina_config')); 
    }
    
    public function registrar_opciones() { 
        register_setting('wc_cantidad_descuentos_group', 'wc_cantidad_descuentos_config'); 
    }
    
    public function mostrar_pagina_config() {
        ?>
        <div class="wrap">
            <h1>Configuración de Descuentos</h1>
            <form method="post" action="options.php">
                <?php settings_fields('wc_cantidad_descuentos_group'); ?>
                <table class="form-table">
                    <tr>
                        <th>Rangos</th>
                        <td>
                            <?php foreach ($this->opciones['rangos'] as $i => $rango): ?>
                            <div style="margin-bottom: 5px;">
                                Min: <input type="number" name="wc_cantidad_descuentos_config[rangos][<?php echo $i; ?>][min]" value="<?php echo $rango['min']; ?>" style="width:60px;"> 
                                Max: <input type="number" name="wc_cantidad_descuentos_config[rangos][<?php echo $i; ?>][max]" value="<?php echo $rango['max']; ?>" style="width:60px;"> 
                                Dto%: <input type="number" name="wc_cantidad_descuentos_config[rangos][<?php echo $i; ?>][descuento]" value="<?php echo $rango['descuento']; ?>" style="width:60px;">
                            </div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}

new WC_Cantidad_Descuentos_Configurable();
