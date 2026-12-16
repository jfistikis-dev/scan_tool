<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\StockOutLogModel;
use App\Models\ProductModel;
use App\Models\ProductLogModel;

class SalesController extends BaseController
{
	public function index(): string   {
        $data['title'] = "scan-ME :: Ταμείο / Πωλήσεις προϊόντων";
        $productModel       = new ProductModel();

        $data['products'] = $productModel->select('*, description AS name')->findAll();
        
	    return view('salesMainScreen', $data);
	}


    public function ajaxNewSalesEntry() {

        $barcode    = $this->request->getVar( "barcode" );
        $product    = (new ProductModel())->getProductByBarcode( trim($barcode) );
        
        return !$product ? 
                $this->response->setJSON( [ 
                    'data'   => null,
                    'log'    => null,
                    'html'   => '' 
                ] ): 
                $this->response->setJSON( [ 
                    'data'   => $product,
                    'html'   => view('components/sales_item_entry', [ 'item' => $product ] ), 
                    'log'    => (new ProductLogModel())
                                        ->select('product_logs.*, measuring_units.name as measuring_unit_name')
                                        ->join( "measuring_units", "measuring_units.id = product_logs.measuring_unit_id", "left" )
                                        ->where( "product_id", $product[ 'id' ] )
                                        ->orderBy( "id", "DESC" )
                                        ->findAll( 15, 0 )
                ] );


    }

	public function store () {

        // The basket is sent as a JSON body: { sale_uid: "...", products: [ {id, quantity, price}, ... ] }
        // (JSON is not subject to PHP's max_input_vars limit, unlike form-encoded posts)
        $body            = $this->request->getJSON(true);
        $basket_products = is_array($body) ? ($body['products'] ?? null) : null;
        $sale_uid        = is_array($body) ? ($body['sale_uid'] ?? '') : '';

        if ( !is_array($basket_products) || count($basket_products) < 1 ) {
            return $this->__saleError( 'Το καλάθι είναι άδειο.' );
        }

        // The page makes one sale_uid for each basket. A second request with the same
        // sale_uid (double click, retry after a lost answer) is the same sale, not a new one.
        // A page that was opened before this version sends no sale_uid: it must be reloaded.
        if ( !is_string($sale_uid) || !preg_match('/^[a-f0-9]{16}$/', $sale_uid) ) {
            return $this->__saleError( 'Η σελίδα του ταμείου είναι παλιά. Πατήστε F5 και δοκιμάστε ξανά. Η πώληση δεν καταχωρήθηκε.' );
        }

        // Check all lines before we save anything.
        $lines = [];
        foreach ( $basket_products as $item ) {
            $id       = is_array($item) ? filter_var( $item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]] ) : false;
            $quantity = is_array($item) ? $this->__toDecimal( $item['quantity'] ?? null ) : null;
            $price    = is_array($item) ? $this->__toDecimal( $item['price'] ?? 0 ) : null;

            if ( $id === false ) {
                return $this->__saleError( 'Λάθος προϊόν στο καλάθι. Η πώληση δεν καταχωρήθηκε.' );
            }
            if ( $quantity === null || bccomp( $quantity, '0', 2 ) <= 0 || bccomp( $quantity, self::DECIMAL_MAX, 2 ) > 0 ) {
                return $this->__saleError( 'Λάθος ποσότητα σε είδος του καλαθιού. Η ποσότητα πρέπει να είναι μεγαλύτερη από 0. Η πώληση δεν καταχωρήθηκε.' );
            }
            if ( $price === null || bccomp( $price, '0', 2 ) < 0 || bccomp( $price, self::DECIMAL_MAX, 2 ) > 0 ) {
                return $this->__saleError( 'Λάθος τιμή σε είδος του καλαθιού. Η πώληση δεν καταχωρήθηκε.' );
            }

            $lines[] = [ 'id' => $id, 'quantity' => $quantity, 'price' => $price ];
        }

        $productModel       = new ProductModel();
        $productLogModel    = new ProductLogModel();
        $group_uid          = date('Ymd_His') . '_' . $sale_uid;
        $product_ids        = array_values( array_unique( array_column( $lines, 'id' ) ) );
        sort( $product_ids );

        $db = \Config\Database::connect();

        try {
            // Strict SQL mode for this sale only: a value that does not fit in its column must
            // stop the sale. Without it, MariaDB cuts the value (stock -99999999.99) and saves it.
            // (Not in Config/Database.php: the Excel import still needs the non-strict mode.)
            $db->query( "SET SESSION sql_mode = CONCAT(@@SESSION.sql_mode, ',STRICT_ALL_TABLES')" );

            $db->transBegin();

            // Lock the products of the basket until the commit. Another sale or a stock change
            // of the same product waits here, so no stock change is lost.
            // ORDER BY id: two sales lock their products in the same order, so they can not deadlock.
            $rows = $db->query(
                'SELECT * FROM ' . $db->prefixTable('products') . ' WHERE id IN ? ORDER BY id FOR UPDATE',
                [ $product_ids ]
            )->getResultArray();

            $products = array_column( $rows, null, 'id' );

            if ( count($products) !== count($product_ids) ) {
                $db->transRollback();
                return $this->__saleError( 'Το προϊόν δεν βρέθηκε στην βάση. Η πώληση δεν καταχωρήθηκε.' );
            }

            // Is this sale saved already? We check after the locks: if the same request runs
            // in parallel, it has finished by now and we see its rows.
            $already_saved = $productLogModel
                                ->where( 'type_id', PRODUCT_LOG_TYPE_SELLING )
                                ->like( 'group_uid', '_' . $sale_uid, 'before' )
                                ->countAllResults() > 0;

            if ( $already_saved ) {
                $db->transRollback();
                return $this->response->setJSON( [
                    'success'   => 'Η πώληση είχε ήδη καταχωρηθεί. Δεν καταχωρήθηκε δεύτερη φορά.',
                    'duplicate' => true,
                ] );
            }

            // Updating product's stock && create a sales history.
            // Stock / brand / supplier / unit are read from the DB, not from the browser,
            // so a stale page can't overwrite a newer stock value.
            foreach ( $lines as $line ) {
                $product   = $products[ $line['id'] ];
                $old_stock = (string) $product['stock'];
                $new_stock = bcsub( $old_stock, $line['quantity'], 2 );

                if ( bccomp( $new_stock, '-' . self::DECIMAL_MAX, 2 ) < 0 ) {
                    $db->transRollback();
                    return $this->__saleError( 'Το απόθεμα του προϊόντος «' . $product['description'] . '» βγαίνει εκτός ορίων. Ελέγξτε την ποσότητα. Η πώληση δεν καταχωρήθηκε.' );
                }

                $productModel->update( $product['id'], [ 'stock' => $new_stock ] );

                $productLogModel->insert([
                    'type_id'           => PRODUCT_LOG_TYPE_SELLING,
                    'measuring_unit_id' => $product['measuring_unit_id'],
                    'brand_id'          => $product['brand_id'],
                    'supplier_id'       => $product['supplier_id'],
                    "product_id"        => $product['id'],
                    "quantity"          => $line['quantity'],
                    "selling_price"     => $line['price'],
                    "old_stock"         => $old_stock,
                    "new_stock"         => $new_stock,
                    "group_uid"         => $group_uid
                ]);

                // the same product can be on two lines: the next line starts from the new stock
                $products[ $line['id'] ]['stock'] = $new_stock;
            }

            if ( $db->transStatus() === false ) {
                $db->transRollback();
                return $this->__saleError( lang('Notification.title_error') . '. Η πώληση δεν καταχωρήθηκε.' );
            }

            $db->transCommit();

        } catch ( \Throwable $e ) {
            $db->transRollback();
            log_message( 'error', 'Sale ' . $group_uid . ' not saved: ' . $e->getMessage() );
            return $this->__saleError( 'Σφάλμα στη βάση δεδομένων. Η πώληση δεν καταχωρήθηκε.' );
        }

        return  $this->response->setJSON( [ 'success' => lang('Notification.title_save_success') ] );

    }

    // The largest value of a DECIMAL(10,2) column (stock, quantity, prices).
    private const DECIMAL_MAX = '99999999.99';

    private function __saleError( string $message ) {
        return $this->response->setJSON( [ 'error' => true, 'message' => $message ] );
    }

    // A number from the browser as a string with 2 decimals (the columns are DECIMAL(10,2)),
    // or null if it is not a valid, finite number.
    private function __toDecimal( $value ): ?string {
        if ( is_bool($value) || !is_numeric($value) ) { return null; }

        $number = (float) $value;
        if ( !is_finite($number) ) { return null; }

        return number_format( $number, 2, '.', '' );
    }
}
