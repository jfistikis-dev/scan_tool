<?=$this->extend("common/main")?>

<?=$this->section("content")?>
	
	
	<!-- HEADER TOP BLACK -->
	<div class="row navbar navbar-dark sticky-top bg-dark p-0 shadow">&nbsp;</div>
	
	
	<div class="row featurette class-tamio" >

        <!-- MAIN PANEL -->
		<div class="col-md-8 " >
			<div class="card mt-3 h-100 mh-100" > 
				<div class="card-body" >
                    <div class="d-flex justify-content-between d-inline-block">
                        <h1 class="card-title mb-0">TAMEIO<sup class="text-danger ">&nbsp;<small><b>1v3</b></small></sup></h1>
                        <button type="button" class="btn h-auto btn-empty-basket"><i class="bi bi-arrow-clockwise"></i></button>
                    </div>

					<hr>
                    <div style="overflow-y: scroll;height:calc(100vh - 240px);">
                        <ul class="list-group basket">

                            <div class="card mb-3 list-group-item  p-2 add-basket-item" style="border-style: dashed">

                                <div class="card-body text-center rounded btn-add-item-to-basket" role="button">
                                   <h5 ><i class="bi bi-cart-plus"></i> - Προσθήκη είδους</h5>
                                </div>
                            </div>

                        </ul>

                        <!-- TOAST SUCCESS MESSAGE -->
                        <div aria-live="polite" aria-atomic="true" class="position-relative ">
                            <div class="toast-container position-absolute p-3 top-0 start-50 translate-middle-x" id="toastPlacement" data-original-class="toast-container position-absolute p-3">
                                <div class="toast fade" id="myToast" role="alert" aria-live="assertive" aria-atomic="true">
                                    <div class="toast-header">
                                        <strong class="me-auto"><i class="bi-gift-fill"></i> Eπιτυχία!</strong>
                                    </div>
                                    <div class="toast-body">
                                        Η πώληση, μόλις καταχωρήθηκε με επιτυχία. Μπορείς να την δείς <a href="#">εδώ!</a>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>


                </div>
			
			</div>
        </div>

		<!-- RIGHT PANEL -->
		<div class="col-md-4">

            <div class="card border-0">
                <button class="btn btn-primary mt-3 btn-lg gap-2 btn-exit" onclick="window.location='<?php echo base_url(); ?>'" type="button"><i class="bi bi-arrow-bar-left"></i> Έξοδος</button>
            </div>
            <!-- Product Log -->
            <div class="card mt-3" >
                <div class="card-body" >
                    <?= view("components/product_log", [
                        'url' => base_url('products/ajaxBarcodeSearch?barcode='),
                        'height'    => 'calc(100vh - 450px)'
                    ]) ?>
                </div>
                    
            </div>

            <!-- Total Sum -->
            <div class="mt-3 text-white card border-0" >

                <div class="row" style="height: 125px;margin: 0px;" >
                    <!-- save basekt button -->
                    <div style="position:absolute;top: 0;left: 0;z-index: 9;margin-top: -5px;margin-left: 20px;">
                        <div class="rounded-circle bg-white " style="margin-left:-18px;width: 124px;height:135px">
                            <button id="submitSale" class="btn btn-outline-primary  text-center rounded-circle  pb-2 btn-save-basket" style="font-size:65px;margin-top:8px;margin-left:-6px;width: 120px;height:120px">
                                <i class="bi bi-cart-check"></i>
                            </button>
                        </div>
                    </div>

                    <!-- total sum -->
                    <div class="bg-light card col-10 ms-auto position-relative border-secondary" >

                        <div class="card-body position-absolute top-50 end-0 translate-middle-y text-end text-secondary
                                    d-flex align-items-end flex-column"
                            style="max-width: 100%; box-sizing: border-box;">
                            <h1 class="pb-0 mb-0 border-bottom"><span class="total-sum">0.00</span></h1>

                            <div >
                                <h5><span class="total-pcs">0</span>&nbsp;Τεμ </h5>
                            </div>

                            <div class="border-top">
                                <small>Με έκπτωση 10% : </small><span class=""><b><span class="total-discount">0.00</span> €</b></span>
                            </div>


                        </div>
                    </div>
                </div>

            </div>

        </div>

        <!-- Toast messages -->
		<?= $this->include('common/toast') ?>


    </div>


    <!-- modal with products -->
    <div class="col-6">
        <?= view('/components/live_modal', [
            'button'        => 'btn-add-item-to-basket',
            'name'          => 'description', 
            'v_name'        => 'Προϊόν',
            'v_name_plural' => 'Προϊόντα',
            'rest_url'      => 'products/ajaxProductList', // search, sort, delete, insert
            'rest_actions'  => [
                'sort'      => 'sort',
                'search'    => '', 
                ],
            'items'         => $products ,
            
            ]) ?>
    </div>


    <!-- managing basket functions  -->
    <script>

        let basketProductList = [];
        let _saleInProgress = false; // true while the basket is being saved
        let _saleUid = null;         // id of the sale for this basket content; the server saves an id only one time

        function __newSaleUid () {
            // crypto.getRandomValues works also on plain http (crypto.randomUUID does not)
            const bytes = new Uint8Array(8);
            crypto.getRandomValues(bytes);
            return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
        }

        // The basket content changed: the next save is a new sale with a new id.
        function __basketChanged () {
            _saleUid = null;
        }

        function __updateProductPriceInHtml($node) {

            let barcode = String($node.closest('.basket-item').data('barcode'));
            let productHtml = __getProductFromHtml(barcode);

            if (!productHtml) return;

            let product = __getProductFromList(barcode);

            if (!product) return;

            // Read the exact quantity entered by the user
            let quantity = SFNumberFunctions._parseNumber(  productHtml.find(".quantity-input").val()  );

            let price = SFNumberFunctions._parseNumber( productHtml.find(".price-input").val() );

            if ( Number(product.basketQuantity) !== quantity || parseFloat(product.basketPrice) !== price ) {
                __basketChanged();
            }

            // REPLACE the quantity; do not increment it
            product.basketQuantity = quantity;
            product.basketPrice = price;

            console.log (product.basketQuantity)

            __renderBasketDisplay();
        }

        function __getProductFromList( barcode ) {
            return basketProductList.find(
                        product => String(product.data.barcode) === String(barcode)
                    ) || null;
        }
        
        function __getProductFromHtml ( barcode ) {
            
            let foundItem = null;
            $(".basket>.basket-item").each ( function () {
                let barcodeStr = $(this).data("barcode").toString();
                if ( barcodeStr === barcode ) {
                    foundItem = $(this);
                }
            })
            return foundItem;
        }

        function __removeProductFromBasket ( product ) {
            
            // remove from list first
            let productIndex = basketProductList.findIndex(p => p.data.barcode === product.data.barcode);
            basketProductList.splice( productIndex, 1 );
            
            // remove from html
            __getProductFromHtml( product.data.barcode ).remove();
            if ( product.data.id == $(".product-log-list").attr("data-product-id") ) {  __clearProductLogs(); }

            __basketChanged();

            // update basket display
            __renderBasketDisplay ();
            
        }

        function __addProductToBasket ( product ) {
            
            product.basketQuantity  = 1;
            product.basketPrice     = product.data.selling_price;
            
            // add to list
            basketProductList.push( product );
            // add to html
            $(".basket").find(".add-basket-item").before( product.html );

            // update price in html
            let $productHtml = __getProductFromHtml( product.data.barcode );
            $productHtml.find(".price-input").val( SFNumberFunctions._displayNumber( product.basketPrice , 2 )) ;

            __basketChanged();

            // update basket display
            __renderBasketDisplay ();
        }

        function __updateProductQuantity(product, quantity = 1) {

            let productIndex = basketProductList.findIndex(
                p => String(p.data.barcode) === String(product.data.barcode)
            );

            if (productIndex === -1) return;

            let currentQuantity = SFNumberFunctions._parseNumber(
                basketProductList[productIndex].basketQuantity
            );

            let increment = SFNumberFunctions._parseNumber(quantity);

            basketProductList[productIndex].basketQuantity =
                currentQuantity + increment;

            __basketChanged();

            let productHtml = __getProductFromHtml(
                String(product.data.barcode)
            );

            productHtml.find(".quantity-input").val(
                SFNumberFunctions._displayNumber(
                    basketProductList[productIndex].basketQuantity,
                    2
                )
            );

            __renderBasketDisplay();
        }

        function __renderBasketDisplay () {

            let totalSum    = 0;
            let totalPcs    = 0;
            let totalDiscount = 0;

            basketProductList.forEach ( product => {
                totalSum        += parseFloat( product.basketPrice ) * parseFloat( product.basketQuantity );
                totalPcs        += parseFloat( product.basketQuantity );
                totalDiscount   += ( parseFloat( product.basket_price ) - parseFloat( product.basketPrice ) ) * parseFloat( product.basketQuantity );
                
                // update total price in List
                product.totalPrice = product.basketPrice   * product.basketQuantity ;
                // update total price in html
                let $productHtml = __getProductFromHtml( product.data.barcode );
                $productHtml.find(".basket-item-sum").text ( SFNumberFunctions._displayCurrency ( product.totalPrice, 2  ) );
                
            });

            $(".total-sum").text( SFNumberFunctions._displayCurrency(totalSum, 2) );
            $(".total-pcs").text( SFNumberFunctions._displayNumber(totalPcs, 2) );
            $(".total-discount").text( SFNumberFunctions._displayNumber(totalDiscount, 2) );


        }
        
        function __clearBasket () {
            $(".list-group.basket>.basket-item").each( function () {
                let barcode = $(this).data("barcode");
                
                let product = __getProductFromList ( barcode.toString() );
                __removeProductFromBasket ( product );
            })
        }
    
        function __toEuropeanDate(datetimeStr) {
            // Split date and time
            const [datePart, timePart] = datetimeStr.split(' ');
            const [year, month, day] = datePart.split('-');
            
            // Return in European format
            return `${day}-${month}-${year} ${timePart}`;
        }
    </script>

    <!-- DOM event functions -->
    <script>
        // when scanned a new item
        // The scanner types '@' + barcode + Enter (or Tab), very fast. A scan starts with '@'.
        // The listener runs in the capture phase, before the focused input or button gets the keys,
        // and it stops all keys of a scan. So:
        //  - the barcode digits do not go into a focused quantity or price field,
        //  - the last Enter does not press a focused button (for example the save button),
        //  - the last Tab does not move the focus.
        $(document).ready(function () {

            let barcode = '';
            let timer;

            document.addEventListener('keydown', function (e) {

                // not a scan: normal typing goes to the page as before
                if ( barcode === '' && e.key !== '@' ) { return; }

                e.preventDefault();
                e.stopPropagation();
                clearTimeout(timer);

                // Enter or Tab — scanner done
                if ( e.key === 'Enter' || e.key === 'Tab' ) {
                    const scanned = barcode.substring(1); // cut the '@'
                    barcode = '';

                    if ( scanned.length > 2 ) {
                        console.log('Scanned barcode:', scanned);
                        ajaxGetItemData( scanned );
                    }
                    return;
                }

                // Ignore special keys (Shift, ...)
                if ( e.key.length === 1 ) {
                    barcode += e.key;
                }

                // No key for 100 ms: it was not a scan, forget it
                timer = setTimeout(() => barcode = '', 100);
            }, true);

        });

        // delete an item from list ... 
        $("body").on( "click", ".delete-area", function (event ) {
            event.preventDefault();
            event.stopPropagation();
            
			Swal.fire({

                title: "Είστε σίγουρος?",
                text: "Δεν είναι δυνατή η επαναφορά!",
                icon: "question",
                showCancelButton: true,
                confirmButtonColor: "#3085d6",
                cancelButtonColor: "#d33",
                confirmButtonText: "Ναί, διαγραφή!"
                }).then((result) => {
                    if (result.isConfirmed) {
                        let product = __getProductFromList ( $(this).parent().data("barcode").toString() );
                        __removeProductFromBasket ( product );
                        Swal.fire({title: "Διαγράφηκε!",text: "Η εγγραφή διαγράφηκε με επιτυχία.",icon: "success"});
                    }
            });
           
        });


        // change item's quantity or price
        $(document).on("input change keyup", "input", function (e) {
           
           if ( this.classList.contains("quantity-input") ||  this.classList.contains("price-input") ) {
                __updateProductPriceInHtml($(this));
            }

        });
		
		
		// on setting focus... select the text!
		$(document).on( 'focus', '.price-input,.quantity-input', function() {
			const input = this;
			const length = input.value.length;
			input.setSelectionRange(length, length);
			
			setTimeout(() => $(this).select(), 100); 
		});
		

        // empty the basket 
        $(document).on( "click", ".btn-empty-basket", function () {
            __clearBasket ();
            __clearProductLogs ();
        });

        // save basket
        $("body").on( "click", ".btn-save-basket", async function () {

            // One save at a time: a second click while the sale is saved does nothing.
            if ( _saleInProgress ) { return; }

            if ( basketProductList.length === 0 ) {
                return show_toast("Το καλάθι είναι άδειο.", "warning");
            }

            // Send only what the server needs. Posting the full product objects
            // (html, product logs, ...) explodes into thousands of form fields
            // and hits PHP's max_input_vars limit after a few items.
            let products = basketProductList.map( product => ({
                id:       product.data.id,
                quantity: product.basketQuantity,
                price:    product.basketPrice
            }));

            if ( products.some( product => !(parseFloat(product.quantity) > 0) ) ) {
                return show_toast("Κάθε είδος πρέπει να έχει ποσότητα μεγαλύτερη από 0.", "error");
            }

            // Same basket = same id. If this request is sent again, the server does not save it again.
            if ( _saleUid === null ) { _saleUid = __newSaleUid(); }

            const $button = $(this);
            _saleInProgress = true;
            $button.prop("disabled", true).blur();

            try {
                const serverData = await $.ajax({
                    method: "POST",
                    url: "sales",
                    contentType: "application/json",
                    data: JSON.stringify({ sale_uid: _saleUid, products: products }),
                    dataType: "json",
                });

                // keep the basket on error, so the sale can be retried
                if ( serverData.error ) { return show_toast(serverData.message, "error"); }

                __clearBasket ();
                __clearProductLogs ();
                _saleUid = null;
                show_toast(serverData.success, serverData.duplicate ? "warning" : "success");

            } catch (xhr) {
                // No valid answer: maybe the sale is saved, maybe not. The basket and its id stay,
                // so a new press of the button can not save the same sale two times.
                show_toast("Δεν ήρθε απάντηση από τον server. Πατήστε ξανά το κουμπί αποθήκευσης. Η πώληση δεν θα καταχωρηθεί δύο φορές.", "error");

            } finally {
                _saleInProgress = false;
                $button.prop("disabled", false);
            }
        });

        $("body").on("click", ".basket>.basket-item", function (event ) {
            __ajaxGetProductLog ( $(this).data("barcode").toString() );
        });

        // add new product button
        $("body").on("click", ".basket>.basket-item", function (event){


        })

        
        // An ITEM SELECTED from modal list 
        $("body").on ("click", "#description-modal ul li a.dropdown-item", function () {
            let barcode = $(this).attr('data-barcode')
            ajaxGetItemData ( barcode  )
        });


        function ajaxGetItemData ( $barcodeStr ) {
            
            $.ajax({
                method: "POST",
                url: "sales/ajax-sales-entry",
                data: { barcode: $barcodeStr },
                dataType: "json",
                success: function (serverData) {

                    // The basket is being saved. An item added now is not in the sale,
                    // but it is removed from the basket when the save ends.
                    if ( _saleInProgress ) {
                        return show_toast("Η πώληση αποθηκεύεται. Σαρώστε ξανά το είδος σε λίγο.", "warning");
                    }

                    __clearProductLogs ();

                    if ( serverData.data != null ) {
                        let product = __getProductFromList ( $barcodeStr );
                        
                        product != null ? __updateProductQuantity ( product, 1) : __addProductToBasket( serverData );

                        __renderProductLogsFromProductData ( serverData );

                    
                    } else {
                        Swal.fire({title: "Εύρεση προϊόντος", icon: "error",text: "Το προϊόν ... δεν βρέθηκε στην βάση!!."});
                    }
                }
            });


        }

    </script>

<?=$this->endSection()?>
