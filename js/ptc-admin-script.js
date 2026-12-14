jQuery(document).ready(function ($) {

    function ptcShowToast(message, type = 'error') {
        const text = message || 'Something went wrong. Please try again.';

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: type,
                title: text,
                showConfirmButton: false,
                timer: 5000,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.style.zIndex = '999999';
                    const container = toast.closest('.swal2-container');
                    if (container) {
                        container.style.zIndex = '999999';
                    }
                }
            });
            return;
        }

        let $container = $('#ptc-global-toast-container');
        if (!$container.length) {
            $container = $('<div id="ptc-global-toast-container" style="position:fixed;top:40px;right:20px;z-index:999999;max-width:380px;"></div>').appendTo('body');
        }

        const borderColor = type === 'success' ? '#46b450' : '#dc3232';
        const $toast = $('<div>', {
            text: text,
            css: {
                background: '#fff',
                color: '#1d2327',
                borderLeft: `4px solid ${borderColor}`,
                padding: '12px 16px',
                marginBottom: '10px',
                borderRadius: '4px',
                boxShadow: '0 4px 12px rgba(0, 0, 0, 0.15)',
                fontSize: '13px'
            }
        });
        $container.append($toast);
        setTimeout(() => $toast.fadeOut(300, () => $toast.remove()), 5000);
    }

    function ptcExtractErrorMessage(xhr, fallback = 'An unexpected error occurred.') {
        const res = xhr?.responseJSON || xhr || {};
        const data = res.data;

        if (typeof data === 'string' && data.trim()) {
            return data;
        }

        if (data && typeof data.message === 'string' && data.message.trim()) {
            return data.message;
        }

        if (typeof res.message === 'string' && res.message.trim()) {
            return res.message;
        }

        const errors = data?.errors || res.errors;
        if (errors && typeof errors === 'object') {
            const firstVal = Object.values(errors).flat().find(Boolean);
            if (firstVal) {
                return String(firstVal);
            }
        }

        return xhr?.statusText && xhr.statusText !== 'error' ? xhr.statusText : fallback;
    }

    window.ptcShowToast = ptcShowToast;
    window.ptcExtractErrorMessage = ptcExtractErrorMessage;

    let orderData = {};
    /** When true, merchant country_id is 1: hide city/zone/area and do not fetch them */
    let ptcSkipLocationFields = false;
    const nameInput = $('#ptc_wc_order_name');
    const phoneInput = $('#ptc_wc_order_phone');
    const shippingAddressInput = $('#ptc_wc_shipping_address');
    const totalPriceDom = $('#ptc_wc_order_total_price');
    const totalPriceInput = $('#ptc_wc_order_price');
    const totalWeightInput = $('#ptc_wc_order_weight');
    const totalQuantityInput = $('#ptc_wc_order_quantity');
    const orderItemsDom = $('#ptc_wc_order_items');
    const orderTotalItemsDom = $('#ptc_wc_total_order_items');
    const ptcModal = $('#ptc-custom-modal');
    const hubSelection = $('.ptc-field-hub-selection');
    const secondaryPhoneInput = $('#ptc_wc_order_secondary_phone');
    const cityInput = $('#city');
    const zoneInput = $('#zone');
    const areaInput = $('#area');
    const itemDescriptionInput = $('#ptc_wc_item_description');
    const specialInstructionInput = $('#ptc_wc_special_instruction');
    const storeIdInput = $('#store');
    const deliveryTypeInput = $('#ptc_wc_delivery_type');
    const itemTypeInput = $('#ptc_wc_item_type');
    const loading = $("#ptc-loading-img");

    $('.ptc-open-modal-button').on('click', async function (e) {
        e.preventDefault();
        //hubSelection.hide();
        var orderID = $(this).data('order-id');
        $('#ptc_wc_order_number').val(orderID);  // Set the Order ID in a hidden field
        ptcModal.show();
        clearModalData();
        clearErrorMessages()
        await getOrderInfoAndPopulateModalData(orderID);
    });

    $('.close').on('click', function () {
        $('#custom-modal').hide();
        orderData = {};
    });

    // Close the modal if clicked outside the modal content
    ptcModal.on('click', function (e) {
        if ($(e.target).closest('.modal-content').length === 0) {
            ptcModal.hide();
            orderData = {};
        }
    });

    let getOrderInfoAndPopulateModalData = async function (orderID) {
        loading.fadeIn()
        $.post(ajaxurl, {
            action: 'get_wc_order',
            order_id: orderID
        }, async function (response) {
            orderData = response.data;
            await populateModalData();
            loading.fadeOut()
        });
    }

    let populateModalData = async function () {
        if (orderData) {
            // Resolve whether to skip city/zone/area (country_id === 1)
            try {
                const userRes = await LocationDataManager.getUserInfo();
                ptcSkipLocationFields = !!(userRes && userRes.data && userRes.data.country_id === 1);
            } catch (e) {
                ptcSkipLocationFields = false;
            }

            if (ptcSkipLocationFields) {
                hubSelection.hide();
                cityInput.removeAttr('required');
                zoneInput.removeAttr('required');
                areaInput.removeAttr('required');
            } else {
                hubSelection.show();
                cityInput.attr('required', 'required');
                zoneInput.attr('required', 'required');
            }

            // When country_id !== 1, require preloaded location data
            const hasData = LocationDataManager.loadFromStorage();
            if (!ptcSkipLocationFields && !hasData) {
                $('#ptc-single-preload-container').show();
                $('.courier-settings').hide();
                $('#ptc-submit-button').hide();
                return;
            }

            $('#ptc-single-preload-container').hide();
            $('.courier-settings').show();
            $('#ptc-submit-button').show();

            const defaults = orderData.pathao;
            nameInput.val(defaults.recipient_name);
            phoneInput.val(defaults.recipient_phone);
            shippingAddressInput.val(defaults.recipient_address);
            secondaryPhoneInput.val(defaults.recipient_secondary_phone);
            specialInstructionInput.val(defaults.special_instruction);
            deliveryTypeInput.val(defaults.delivery_type);
            itemTypeInput.val(defaults.item_type);

            totalPriceDom.html(`${orderData.total} ${orderData.currency}`);

            // check payment date, if payment date is available then set total price to 0
            if (orderData?.payment_date) {
                $('#ptc_wc_order_payment_status').html('paid');
            } else {
                $('#ptc_wc_order_payment_status').html('unpaid');
            }

            totalPriceInput.val(defaults.amount_to_collect);
            totalWeightInput.val(defaults.item_weight);
            totalQuantityInput.val(defaults.item_quantity);

            let orderItems = '';

            orderData?.items?.forEach(function (item) {
                orderItems += `
                <li> 
                    <img width="40px" src="${item.image}" /> 
                    ${item.name}, 
                    Price: ${item.price} ${orderData.currency}, 
                    Quantity: ${item.quantity}  
                    <a href="${item.product_url}">Detail</a>
                </li>`;
            });

            orderTotalItemsDom.html(orderData?.total_items);
            orderItemsDom.html(orderItems);

            await populateStores(defaults.store_id);
            if (!ptcSkipLocationFields) {
                let defaultCityId = defaults.recipient_city;
                let defaultZoneId = defaults.recipient_zone;
                let defaultAreaId = defaults.recipient_area;
                await populateCityZoneArea(defaultCityId, defaultZoneId, defaultAreaId);
            }

            itemDescriptionInput.val(defaults.item_description);
        }
    }

    let clearModalData = function () {
        nameInput.val('');
        phoneInput.val('');
        shippingAddressInput.val('');
        totalPriceDom.html('');
        orderItemsDom.html('');
        orderTotalItemsDom.html('');
        totalPriceInput.val('');
        totalWeightInput.val('');
        totalQuantityInput.val('');
        secondaryPhoneInput.val('');
        cityInput.val('');
        zoneInput.val('');
        areaInput.val('');
        itemDescriptionInput.val('');
        specialInstructionInput.val('');
        storeIdInput.val('');
        deliveryTypeInput.val('48');
        itemTypeInput.val('2');
    }

    $('#ptc-submit-button').on('click', function (event) {

        let orderId = $('#ptc_wc_order_number').val();
        const orderData = {
            merchant_order_id: orderId,
            recipient_name: nameInput.val(),
            recipient_phone: phoneInput.val().replace('+88', ''),
            recipient_secondary_phone: secondaryPhoneInput.val().replace('+88', ''),
            recipient_address: shippingAddressInput.val(),
            recipient_city: +cityInput.val() || 0,
            recipient_zone: +zoneInput.val() || 0,
            recipient_area: +areaInput.val() || 0,
            item_description: itemDescriptionInput.val() || '',
            special_instruction: specialInstructionInput.val() || '',
            amount_to_collect: totalPriceInput.val(),
            store_id: +storeIdInput.val() || 0,
            delivery_type: deliveryTypeInput.val(),
            item_type: itemTypeInput.val(),
            item_quantity: totalQuantityInput.val(),
            item_weight: totalWeightInput.val(),
        };

        $.post({
            url: ajaxurl,
            headers: {
                'X-WPTC-Nonce': ptcSettings.nonce
            },
            data: {
                action: "create_order_to_ptc",
                order_data: orderData
            },
            success: function (response) {
                if (response && response.success === false) {
                    ptcShowToast(ptcExtractErrorMessage(response), 'error');
                    return;
                }

                let consignmentId = response.data?.consignment_id;
                let deliveryFee = response.data?.delivery_fee;

                $(`[data-order-id="${orderId}"].ptc-open-modal-button`).parent().html(`
                    <a href="${ptcSettings?.merchantPanelBaseUrl}/courier/orders/${consignmentId}" class="order-view" target="_blank">
                      ${consignmentId}
                    </a>
               `);

                $(`span#${orderId}`).html(`Pending`);
                $(`span#ptc_delivery_fee-${orderId}`).html(deliveryFee);

                ptcModal.hide();

            },
            error: function (response) {

                if (response.status === 401) {
                    ptcShowToast('Unauthorized access. Please reset your token.', 'error');
                    return;
                }

                const errors = response?.responseJSON?.data?.errors;

                if (errors && typeof errors === 'object') {
                    if ('recipient_city' in errors || 'recipient_zone' in errors) {
                        errors['recipient_address'] = 'Wrong address, please select the correct city and zone instead';
                    }

                    showErrorMessages(errors);
                }

                ptcShowToast(ptcExtractErrorMessage(response), 'error');
            }
        });

    });

    function showErrorMessages(errors) {

        const responseFiledMappingWithFieldLabel = {
            'recipient_name': 'name',
            'recipient_address': 'address',
            'recipient_city': 'city',
            'recipient_zone': 'zone',
            'recipient_area': 'area',
            'recipient_phone': 'phone',
            'amount_to_collect': 'collectable-amount',
            'store_id': 'store',
            'delivery_type': 'delivery-type',
            'item_type': 'item-type',
            'item_quantity': 'quantity',
            'item_weight': 'weight',
        };

        if (typeof errors === 'string') {
            ptcShowToast(errors, 'error');
            return;
        }

        if (!errors || typeof errors !== 'object') {
            return;
        }

        for (const [key, value] of Object.entries(errors)) {

            if (responseFiledMappingWithFieldLabel[key]) {
                const errorField = $(`#${responseFiledMappingWithFieldLabel[key]}-error`);
                if (!errorField) {
                    continue;
                }
                errorField.show();
                errorField.html(value);
            }

            $(`#${key}`).next().html(value);
        }
    }

    function clearErrorMessages() {

        const responseFiledMappingWithFieldLabel = {
            'recipient_name': 'name',
            'recipient_address': 'address',
            'recipient_city': 'city',
            'recipient_zone': 'zone',
            'recipient_area': 'area',
            'recipient_phone': 'phone',
            'amount_to_collect': 'collectable-amount',
            'store_id': 'store',
            'delivery_type': 'delivery-type',
            'item_type': 'item-type',
            'item_quantity': 'quantity',
            'item_weight': 'weight',
        };

        for (const [key, value] of Object.entries(responseFiledMappingWithFieldLabel)) {

            const errorField = $(`#${responseFiledMappingWithFieldLabel[key]}-error`);

            if (!errorField) {
                continue;
            }

            errorField.hide();
            errorField.html('');

            $(`#${key}`).next().html('');
        }
    }

    async function populateCityZoneArea(defaultCityId, defaultZoneId, defaultAreaId) {
        const cityDom = $('#city');
        const zoneDom = $('#zone');
        const areaDom = $('#area');

        const cities = await LocationDataManager.getCities();
        let options = '<option value="">Select city</option>';
        cities?.forEach(function (city) {
            options += `<option ${defaultCityId == city.id ? 'selected' : ''} value="${city.id}">${city.name}</option>`;
        });

        cityDom.html(options);

        cityDom.off('change').on('change', async function () {
            zoneDom.html('<option value="">Select Zone</option>');
            areaDom.html('<option value="">Select Area</option>');
            const city_id = $(this).val();
            if (!city_id) return;

            const zones = await LocationDataManager.getZones(city_id);
            let options = '<option value="">Select Zone</option>';
            zones.forEach(function (zone) {
                options += `<option ${defaultZoneId == zone.id ? 'selected' : ''} value="${zone.id}">${zone.name}</option>`;
            });
            zoneDom.html(options);

            if (defaultZoneId && zones.some(z => z.id == defaultZoneId)) {
                zoneDom.trigger('change');
                defaultZoneId = null;
            }
        });

        zoneDom.off('change').on('change', async function () {
            areaDom.html('<option value="">Select Area</option>');
            const zone_id = $(this).val();
            if (!zone_id) return;

            const areas = await LocationDataManager.getAreas(zone_id);
            let options = '<option value="">Select Area</option>';
            areas.forEach(function (area) {
                options += `<option ${defaultAreaId == area.id ? 'selected' : ''} value="${area.id}">${area.name}</option>`;
            });
            areaDom.html(options);
            defaultAreaId = null;
        });

        if (defaultCityId) {
            cityDom.trigger('change');
            defaultCityId = null;
        }
    }

    async function populateStores(preferredStoreId) {
        const stores = await LocationDataManager.getStores();
        let options = '<option value="">Select store</option>';

        let defaultStoreId = preferredStoreId;

        stores?.forEach(function (store) {
            let selected = store.id == defaultStoreId ? 'selected' : '';
            options += `<option ${selected} value="${store.id}">${store.name}</option>`;
        });

        $('#store').html(options);
    }

});



// Preload Button Handler
jQuery(document).ready(function ($) {

    $('#ptc-single-preload-btn').on('click', async function () {
        const $btn = $(this);
        const $progressContainer = $('#ptc-single-preload-progress');
        const $bar = $('#ptc-single-preload-bar');
        const $status = $('#ptc-single-preload-status');
        const $percent = $('#ptc-single-preload-percent');

        $btn.prop('disabled', true);
        $progressContainer.show();
        $bar.css('width', '0%');
        $status.text('Starting...');
        $percent.text('0%');

        try {
            await LocationDataManager.fetchAllWithProgress((current, total, message) => {
                const percentage = Math.round((current / total) * 100);
                $bar.css('width', `${percentage}%`);
                $status.text(message);
                $percent.text(`${percentage}%`);
            });

            // Complete
            $('#ptc-single-preload-container').hide();
            $('.courier-settings').show();
            $('#ptc-submit-button').show();

            alert('Data loaded successfully! Please close and reopen the modal to populate data.');
            $('#ptc-custom-modal').hide();

        } catch (e) {
            console.error(e);
            $status.text('Error occurred. Please try again.');
            $bar.css('background', '#d63638');
            $btn.prop('disabled', false);
        }
    });

    $('#preload-city-zones-btn').on('click', async function () {
        const $btn = $(this);
        const $container = $('#preload-progress-container');
        const $bar = $('#preload-progress-bar');
        const $status = $('#preload-status-text');
        const $percent = $('#preload-percentage');

        if (confirm('This will fetch all city, zone, area, and store data from the API. This process may take a few minutes. Do you want to continue?')) {
            $btn.prop('disabled', true);
            $container.show();
            $bar.css('width', '0%');
            $status.text('Starting...');
            $percent.text('0%');

            try {
                await LocationDataManager.fetchAllWithProgress((current, total, message) => {
                    const percentage = Math.round((current / total) * 100);
                    $bar.css('width', `${percentage}%`);
                    $status.text(message);
                    $percent.text(`${percentage}%`);
                });

                // Show success toast (using the existing showToast function if available in scope, or fallback)
                // Note: showToast is defined in settings-page.php script block, not here.
                // We can assume the user sees the "Complete!" message.
                alert('Data synchronization complete!');

            } catch (e) {
                console.error(e);
                alert('An error occurred during synchronization.');
                $status.text('Error occurred.');
                $bar.css('background', '#d63638');
            } finally {
                $btn.prop('disabled', false);
                setTimeout(() => {
                    $container.fadeOut();
                }, 3000);
            }
        }
    });
});
