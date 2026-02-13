<?php
// Shortcode para listar produtos da DummyJSON
function listar_produtos_api($atts){
    $atts = shortcode_atts(array(
        'limit' => 5, // Quantidade de produtos
    ), $atts, 'listar_produtos_api');

    // Chamada da API
    $response = wp_remote_get('https://dummyjson.com/products?limit='.$atts['limit']);
    if(is_wp_error($response)) return 'Erro ao buscar produtos';

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if(!isset($data['products'])) return 'Nenhum produto encontrado';

    // HTML para exibir os produtos
    $output = '<div class="produtos-grid" style="display:flex;flex-wrap:wrap;gap:20px;">';

    foreach($data['products'] as $produto){
        $output .= '<div class="produto-card" style="border:1px solid #ccc;padding:10px;width:200px;text-align:center;">';
        $output .= '<img src="'.$produto['thumbnail'].'" alt="'.$produto['title'].'" style="width:100%;height:auto;margin-bottom:10px;">';
        $output .= '<h3 style="font-size:16px;margin:5px 0;">'.$produto['title'].'</h3>';
        $output .= '<p style="margin:5px 0;">Preço: $'.$produto['price'].'</p>';
        $output .= '<p style="margin:5px 0;">Estoque: '.$produto['stock'].'</p>';
        $output .= '</div>';
    }

    $output .= '</div>';
    return $output;
}

// Adiciona submenu para importar produtos DummyJSON
function dummyjson_import_menu() {
    add_submenu_page(
        'woocommerce',                // Página pai (WooCommerce)
        'Importar Produtos DummyJSON', // Título da página
        'Importar DummyJSON',          // Título do menu
        'manage_options',              // Permissão
        'dummyjson-import',            // Slug
        'dummyjson_import_page'        // Função que exibe a página
		
    );
}
add_action('admin_menu', 'dummyjson_import_menu');
add_action('admin_menu', 'dummyjson_sync_menu');

// Conteúdo da página do botão
function dummyjson_import_page() {
    if(isset($_POST['import_dummyjson_nonce']) && wp_verify_nonce($_POST['import_dummyjson_nonce'], 'import_dummyjson_action')){
        $result = importar_produtos_dummyjson(); // chama função de importação
        echo '<div class="notice notice-success"><p>'.$result.'</p></div>';
    }

    echo '<div class="wrap">';
    echo '<h1>Importar Produtos DummyJSON</h1>';
    echo '<form method="post">';
    wp_nonce_field('import_dummyjson_action', 'import_dummyjson_nonce');
    echo '<input type="submit" class="button button-primary" value="Importar Produtos">';
    echo '</form></div>';
}

// Função que importa produtos da API
function importar_produtos_dummyjson() {
	
	$limit = 10; // quantidade de produtos por vez
	$skip = 0; // pula a quantidade de produtos
	$response = wp_remote_get("https://dummyjson.com/products?limit=$limit&skip=$skip");

    if(is_wp_error($response)) return 'Erro ao buscar produtos DummyJSON';

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if(!isset($data['products'])) return 'Nenhum produto encontrado';

    $count = 0;

    foreach($data['products'] as $produto) {

        // Verifica se o produto já existe pelo SKU
        $existing = wc_get_product_id_by_sku($produto['id']);
        if($existing) continue; // pular produto existente

        // Criar produto simples
        $new_product = new WC_Product_Simple();
        $new_product->set_name($produto['title']);
        $new_product->set_description($produto['description']);
        $new_product->set_sku($produto['id']);
        $new_product->set_regular_price($produto['price']);
        $new_product->set_stock_quantity($produto['stock']);
        $new_product->set_manage_stock(true);
        $new_product->set_status('publish');
        $product_id = $new_product->save();

		// Adicionar categoria
		if(!empty($produto['category'])){
    		$category_name = sanitize_text_field($produto['category']);
    
   		// Verifica se a categoria já existe
    		$term = term_exists($category_name, 'product_cat');
    		if(!$term){
        		$term = wp_insert_term($category_name, 'product_cat');
    		}
    
    		if(!is_wp_error($term)){
        		$term_id = is_array($term) ? $term['term_id'] : $term;
        		wp_set_object_terms($product_id, (int)$term_id, 'product_cat');
    		}
		}		
		
        // Adicionar imagem destacada
        if(isset($produto['thumbnail']) && !empty($produto['thumbnail'])){
            $image_url = $produto['thumbnail'];
            $image_id = media_sideload_image($image_url, $product_id, $produto['title'], 'id');
            if(!is_wp_error($image_id)){
                $new_product->set_image_id($image_id);
                $new_product->save();
            }
        }
		
        $count++;
    }
	
	$skip += $count;
    return $count.' produtos importados com sucesso! ' .$skip;
}

// Adiciona botão de sincronização de estoque ao submenu
function dummyjson_sync_menu() {
    add_submenu_page(
        'woocommerce',
        'Sincronizar Estoque DummyJSON',
        'Sincronizar Estoque',
        'manage_options',
        'dummyjson-sync',
        'dummyjson_sync_page'
    );
}
add_action('admin_menu', 'dummyjson_sync_menu');

// Página do botão de sincronização
function dummyjson_sync_page() {
    echo '<div class="wrap">';
    echo '<h1>Sincronizar Estoque e Preço DummyJSON</h1>';

    if(isset($_POST['sync_dummyjson_nonce']) && wp_verify_nonce($_POST['sync_dummyjson_nonce'], 'sync_dummyjson_action')){
        $result = sincronizar_estoque_dummyjson();
        echo '<div class="notice notice-success"><p>'.$result.'</p></div>';
    }

    echo '<form method="post">';
    wp_nonce_field('sync_dummyjson_action', 'sync_dummyjson_nonce');
    echo '<input type="submit" class="button button-primary" value="Sincronizar Estoque e Preço">';
    echo '</form></div>';
}

// Função que sincroniza estoque e preço
function sincronizar_estoque_dummyjson() {
    $limit = 100; // quantidade máxima de produtos da API por chamada
    $response = wp_remote_get("https://dummyjson.com/products?limit=$limit");

    if(is_wp_error($response)) return 'Erro ao buscar produtos DummyJSON';
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if(!isset($data['products'])) return 'Nenhum produto encontrado';

    $atualizados = 0;

    foreach($data['products'] as $produto) {
        // Busca produto pelo SKU
        $product_id = wc_get_product_id_by_sku($produto['id']);
        if(!$product_id) continue; // produto não existe

        $product = wc_get_product($product_id);

        // Atualiza estoque e preço
        $product->set_stock_quantity($produto['stock']);
        $product->set_regular_price($produto['price']);
        $product->save();

        $atualizados++;
    }

    return $atualizados . " produtos sincronizados com sucesso!";
}

add_shortcode('listar_produtos', 'listar_produtos_api');
?>