<?php

require_once(__DIR__ . '/../components/config.php');
require_once(REAL_CONFIG_PATH);

require_once(CORE_PATH . 'accounts.php');
?>

window.TransactionsTemplates = window.TransactionsTemplates || {};

TransactionsTemplates.noVAT = {
    templates: [
        { label: "Purchase with Cash", value: "Purchase_Cash" },
        { label: "Purchase with Credit", value: "Purchase_Credit" },
        { label: "Sale with Cash", value: "Sale_Cash" },
        { label: "Sale with Credit", value: "Sale_Credit" },
        { label: "Purchase Return with Cash", value: "PurchaseReturn_Cash" },
        { label: "Purchase Return with Credit", value: "PurchaseReturn_Credit" },
        { label: "Sale Return with Cash", value: "SaleReturn_Cash" },
        { label: "Sale Return with Credit", value: "SaleReturn_Credit" }
    ],

    applyTemplate: function(templateKey, debitAccountElem, creditAccountElem) {
        switch(templateKey){
            case "Purchase_Cash":
                debitAccountElem.value  = "<?php echo EXPENCE_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo CASH_BANK_ACC_CODE; ?>";
                break;
            case "Purchase_Credit":
                debitAccountElem.value  = "<?php echo EXPENCE_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo ACCOUNTS_PAYABLE_ACC_CODE; ?>";
                break;
            case "Sale_Cash":
                debitAccountElem.value  = "<?php echo CASH_BANK_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo INCOME_ACC_CODE; ?>";
                break;
            case "Sale_Credit":
                debitAccountElem.value  = "<?php echo ACCOUNTS_RECEIVABLE_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo INCOME_ACC_CODE; ?>";
                break;
            case "PurchaseReturn_Cash":
                debitAccountElem.value  = "<?php echo CASH_BANK_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo EXPENCE_ACC_CODE; ?>";
                break;
            case "PurchaseReturn_Credit":
                debitAccountElem.value  = "<?php echo ACCOUNTS_PAYABLE_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo EXPENCE_ACC_CODE; ?>";
                break;
            case "SaleReturn_Cash":
                debitAccountElem.value  = "<?php echo INCOME_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo CASH_BANK_ACC_CODE; ?>";
                break;
            case "SaleReturn_Credit":
                debitAccountElem.value  = "<?php echo INCOME_ACC_CODE; ?>";
                creditAccountElem.value = "<?php echo ACCOUNTS_RECEIVABLE_ACC_CODE; ?>";
                break;
            default:
                break;
        }
        if (templateKey) {
            [debitAccountElem, creditAccountElem].forEach(function (el) {
                if (el && typeof el.dispatchEvent === 'function') {
                    el.dispatchEvent(new Event('change'));
                }
            });
        }
    }
};

TransactionsTemplates.withVAT = {
    templates: [
        { label: "Purchase with Cash", value: "Purchase_Cash" },
        { label: "Purchase with Credit", value: "Purchase_Credit" },
        { label: "Sale with Cash", value: "Sale_Cash" },
        { label: "Sale with Credit", value: "Sale_Credit" },
        { label: "Purchase Return with Cash", value: "PurchaseReturn_Cash" },
        { label: "Purchase Return with Credit", value: "PurchaseReturn_Credit" },
        { label: "Sale Return with Cash", value: "SaleReturn_Cash" },
        { label: "Sale Return with Credit", value: "SaleReturn_Credit" }
    ],

    applyTemplate: function(templateKey, primaryAccountElem, primaryPositionElem, secondaryAccountElem) {

        var reversalCheckbox = document.getElementById('vat_reversal');
        if (reversalCheckbox) {
            reversalCheckbox.checked = false;
        }

        switch(templateKey){
            case "Purchase_Cash":
                primaryAccountElem.value   = "<?php echo CASH_BANK_ACC_CODE; ?>";
                primaryPositionElem.value  = "credit";
                secondaryAccountElem.value = "<?php echo EXPENCE_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = false;
                break;
            case "Purchase_Credit":
                primaryAccountElem.value   = "<?php echo ACCOUNTS_PAYABLE_ACC_CODE; ?>";
                primaryPositionElem.value  = "credit";
                secondaryAccountElem.value = "<?php echo EXPENCE_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = false;
                break;
            case "Sale_Cash":
                primaryAccountElem.value   = "<?php echo CASH_BANK_ACC_CODE; ?>";
                primaryPositionElem.value  = "debit";
                secondaryAccountElem.value = "<?php echo INCOME_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = false;
                break;
            case "Sale_Credit":
                primaryAccountElem.value   = "<?php echo ACCOUNTS_RECEIVABLE_ACC_CODE; ?>";
                primaryPositionElem.value  = "debit";
                secondaryAccountElem.value = "<?php echo INCOME_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = false;
                break;
            case "PurchaseReturn_Cash":
                primaryAccountElem.value   = "<?php echo CASH_BANK_ACC_CODE; ?>";
                primaryPositionElem.value  = "debit";
                secondaryAccountElem.value = "<?php echo EXPENCE_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = true;
                break;
            case "PurchaseReturn_Credit":
                primaryAccountElem.value   = "<?php echo ACCOUNTS_PAYABLE_ACC_CODE; ?>";
                primaryPositionElem.value  = "debit";
                secondaryAccountElem.value = "<?php echo EXPENCE_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = true;
                break;
            case "SaleReturn_Cash":
                primaryAccountElem.value   = "<?php echo CASH_BANK_ACC_CODE; ?>";
                primaryPositionElem.value  = "credit";
                secondaryAccountElem.value = "<?php echo INCOME_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = true;
                break;
            case "SaleReturn_Credit":
                primaryAccountElem.value   = "<?php echo ACCOUNTS_RECEIVABLE_ACC_CODE; ?>";
                primaryPositionElem.value  = "credit";
                secondaryAccountElem.value = "<?php echo INCOME_ACC_CODE; ?>";
                if (reversalCheckbox) reversalCheckbox.checked = true;
                break;
            default:
                break;
        }
        if (templateKey) {
            [primaryAccountElem, secondaryAccountElem].forEach(function (el) {
                if (el && typeof el.dispatchEvent === 'function') {
                    el.dispatchEvent(new Event('change'));
                }
            });
        }
    }
};
