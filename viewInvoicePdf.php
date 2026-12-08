<?php
// Start output buffering to capture any stray output/notices
if (!ob_get_level()) {
    ob_start();
}
// Prevent notices and warnings from printing to output buffer and breaking PDF header/data
ini_set('display_errors', '0');

//============================================================+
// File name   : example_006.php
// Begin       : 2008-03-04
// Last Update : 2013-05-14
//
// Description : Example 006 for TCPDF class
//               WriteHTML and RTL support
//
// Author: Nicola Asuni
//
// (c) Copyright:
//               Nicola Asuni
//               Tecnick.com LTD
//               www.tecnick.com
//               info@tecnick.com
//============================================================+

/**
 * Creates an example PDF TEST document using TCPDF
 * @package com.tecnick.tcpdf
 * @abstract TCPDF - Example: WriteHTML and RTL support
 * @author Nicola Asuni
 * @since 2008-03-04
 */
// Include the main TCPDF library (search for installation path).
require_once('tcpdf_include.php');
include_once('dbConnect.php');
// create new PDF document
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// set document information
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('QMS');
$pdf->SetTitle('Invoice');
$pdf->SetSubject('Invoice for Customer');
//$pdf->SetKeywords('TCPDF, PDF, example, test, guide');
// set default header data
//$pdf->SetHeaderData(PDF_HEADER_LOGO, PDF_HEADER_LOGO_WIDTH, PDF_HEADER_TITLE.' 006', PDF_HEADER_STRING);
//$pdf->SetHeaderData(PDF_HEADER_LOGO, PDF_HEADER_LOGO_WIDTH, "Name of the firm here", PDF_HEADER_STRING);
// set header and footer fonts
$pdf->setHeaderFont(Array(PDF_FONT_NAME_MAIN, '', PDF_FONT_SIZE_MAIN));
$pdf->setFooterFont(Array(PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA));

// set default monospaced font
$pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);

// set margins
$pdf->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
$pdf->SetHeaderMargin(PDF_MARGIN_HEADER);
$pdf->SetFooterMargin(PDF_MARGIN_FOOTER);

// set auto page breaks
$pdf->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM);

// set image scale factor
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);

// set some language-dependent strings (optional)
if (@file_exists(dirname(__FILE__) . '/lang/eng.php')) {
    require_once(dirname(__FILE__) . '/lang/eng.php');
    $pdf->setLanguageArray($l);
}

$customerId = ""; //based on this we need to take customer information
$customerName = "";
$customerAddress = "";
$quotation_no = "";
$quotation_date = "";
$firmName = "";
$firmLogo = "";
$firmAddress = "";
$customerAddress = "";
$firmDetails = "";
$firm_id = ""; //based on this we will take logo, address & name etc
$firm_email = "";
$firm_pan_no = "";
$bank_name = "";
$bank_address = "";
$bank_account_no = "";
$ifsc_code = "";
$micr_no = "";
$firmEmail = "";
$firmAddress = "";
$firmContact = "";
$abbrevation = "";
$net_price = "";
$service_tax = "";
$total_amt = "";
$firmSign = "";
$ST="";
$gstdec="";
//get variables from get/post to fill the details php selection code goes here

$invoiceId = isset($_REQUEST['invoiceId']) ? $_REQUEST['invoiceId'] : (isset($_REQUEST['invoice_id']) ? $_REQUEST['invoice_id'] : '');
$invoiceNo = isset($_REQUEST['invoiceNo']) ? $_REQUEST['invoiceNo'] : (isset($_REQUEST['invoice_no']) ? $_REQUEST['invoice_no'] : '');

if (!empty($invoiceId) && !empty($invoiceNo)) {
    $invoice = "SELECT * FROM invoice_details WHERE invoice_id = :invoiceid and invoice_no = :invoiceno";
    $statement = $db->prepare($invoice);
    $statement->bindParam(':invoiceid', $invoiceId);
    $statement->bindParam(':invoiceno', $invoiceNo);
} elseif (!empty($invoiceId)) {
    $invoice = "SELECT * FROM invoice_details WHERE invoice_id = :invoiceid";
    $statement = $db->prepare($invoice);
    $statement->bindParam(':invoiceid', $invoiceId);
} elseif (!empty($invoiceNo)) {
    $invoice = "SELECT * FROM invoice_details WHERE invoice_no = :invoiceno";
    $statement = $db->prepare($invoice);
    $statement->bindParam(':invoiceno', $invoiceNo);
} else {
    http_response_code(400);
    exit('Invoice ID or Number required.');
}
$statement->execute();
$invoiceDetails = $statement->fetch(PDO::FETCH_ASSOC);

if (!$invoiceDetails) {
    http_response_code(404);
    exit('Invoice not found.');
}

$sql = "SELECT consulting_firm_id, firm_name, firm_email, firm_logo, firm_pan_no, bank_name, bank_address, bank_account_no, ifsc_code, micr_no,firm_address, firm_contact, firm_abbrevation, invoice_no,firmSignature FROM consulting_firm WHERE consulting_firm_id = :firm_id";
$statement = $db->prepare($sql);
$statement->bindParam(":firm_id", $invoiceDetails['firm_id']);
$statement->execute();
$firmDetails = $statement->fetch(PDO::FETCH_ASSOC);

if (!$firmDetails) {
    http_response_code(404);
    exit('Consulting firm not found.');
}

$customerDetails = "SELECT * FROM customer_details WHERE customer_id = :customer_id";
$statement = $db->prepare($customerDetails);
$statement->bindParam(":customer_id", $invoiceDetails['customer_id']);
$statement->execute();
$customer = $statement->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    http_response_code(404);
    exit('Customer not found.');
}

$firmLogo = $firmDetails['firm_logo'];
if (!empty($firmLogo) && !file_exists($firmLogo)) {
    $firmLogo = '';
}
$firmName = $firmDetails['firm_name'];
$firmAddress = $firmDetails['firm_address'];
$firmEmail = $firmDetails['firm_email'];
$firmContact = $firmDetails['firm_contact'];
$bank_name = $firmDetails['bank_name'];
$bank_address = $firmDetails['bank_address'];
$bank_account_no = $firmDetails['bank_account_no'];

$ifsc_code = $firmDetails['ifsc_code'];
$micr_no = $firmDetails['micr_no'];
if (!empty($invoiceDetails['bank_abbr'])) {
    require_once __DIR__ . '/payment_schema.php';
    $matchedBankRow = findConsultingFirmBankRow($db, $invoiceDetails['firm_id'], $invoiceDetails['bank_abbr']);
    if ($matchedBankRow) {
        $bank_name = $matchedBankRow['bank_name'];
        $bank_address = $matchedBankRow['bank_address'];
        $bank_account_no = $matchedBankRow['bank_account_no'];
        $ifsc_code = $matchedBankRow['ifsc_code'];
        $micr_no = $matchedBankRow['micr_no'];
    }
}
$firmSign = $firmDetails['firmSignature'];
if (!empty($firmSign) && !file_exists($firmSign)) {
    $firmSign = '';
}
$firmLogoHtml = !empty($firmLogo) ? '<img src="' . $firmLogo . '" alt="logo" height="110" width="110" style="display:block; margin:0; padding:0;">' : '';
$firmSignHtml = !empty($firmSign) ? '<img src="' . $firmSign . '" alt="sign" height="60" width="210"><br/>' : '';
$abbrevation = $firmDetails['firm_abbrevation'];
$firm_pan_no = $firmDetails['firm_pan_no'];

$customerName = $customer['company_name'];
$customName = explode("(",$customerName);
$customerAddress = $customer['company_address'];
$customergst = isset($customer['gst_number']) ? $customer['gst_number'] : '';

$newInvoice = isset($invoiceDetails['invoice_no']) ? $invoiceDetails['invoice_no'] : '';
$quotation_date = !empty($invoiceDetails['invoice_date']) ? date("d-m-Y", strtotime($invoiceDetails['invoice_date'])) : date("d-m-Y");
$net_price = isset($invoiceDetails['net_price']) ? $invoiceDetails['net_price'] : 0;
$service_tax = isset($invoiceDetails['service_tax']) ? $invoiceDetails['service_tax'] : 0;
$tax_type = isset($invoiceDetails['tax_type']) ? $invoiceDetails['tax_type'] : '';

$total_amt = (float)$net_price + (float)$service_tax;

if (empty($service_tax) || (float)$service_tax == 0) {
    $ST = "NA";
} else {
    $ST = $service_tax;
}
$datec = "01-07-2017";  
$d1 = strtotime($quotation_date);
$d2 = strtotime($datec);
if ($d1 > $d2) {
    $gstdec = "<b>GST is not applicable to " . $firmName . " as turnover of firm is less than 20 lac.</b>";
} else {
    $gstdec = "<b>Service tax is not payble</b>";
}
try {
    $invoiceServices = "SELECT * FROM invoice_services WHERE invoice_ids = :id";
    $statement = $db->prepare($invoiceServices);
    $statement->bindParam(':id', $invoiceId);
    $statement->execute();
    $serviceArray = $statement->fetchAll();

    $invoiceServicesAmt = "SELECT service_amount FROM invoice_services WHERE invoice_ids = :id";
    $statement = $db->prepare($invoiceServicesAmt);
    $statement->bindParam(':id', $invoiceId);
    $statement->execute();
    $serviceAmtArray = $statement->fetchAll();
} catch (Exception $e) {
    $serviceArray = [];
    $serviceAmtArray = [];
}

// ---------------------------------------------------------
// remove default header/footer
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetFont('dejavusans', '', 10);
$pdf->SetMargins(15, 5, 5);
$pdf->AddPage();

$invoiceHeading = ($invoiceDetails['firm_id'] == 34) ? 'TAX INVOICE' : 'INVOICE';

// Header
$html = '<table cellpadding="4" cellspacing="0" style="margin:0; padding:0;">
<tr>
    <td width="20%" style="text-align:right; vertical-align:top; padding:0; margin:0;">
        ' . $firmLogoHtml . '
    </td>
    <td width="80%" style="text-align:center; font-size:1.4em; vertical-align:middle; padding:0; margin:0; line-height:1.2;">
        <b>' . $firmName . '</b><br>
        <span style="font-size:0.6em;"><b>' . $firmAddress . '</b></span>
    </td>
</tr>
</table>
<h2 style="text-align:center">' . $invoiceHeading . '</h2>';

$pdf->writeHTML($html, true, false, true, false, '');

// Service Rows
$serviceRow = '';
$serviceDesc = explode(',', isset($invoiceDetails['svc_desc']) ? $invoiceDetails['svc_desc'] : '');
$serviceAmount = explode(',', isset($invoiceDetails['svc_amount']) ? $invoiceDetails['svc_amount'] : '');
$serviceSrNo = 1;
for ($i = 0; $i < count($serviceDesc); $i++) {
    $description = trim($serviceDesc[$i]);
    if ($description !== "") {
        $amount = isset($serviceAmount[$i]) && trim($serviceAmount[$i]) !== "" ? $serviceAmount[$i] : 0;
        $serviceAmountValue = number_format((float) $amount, 2, '.', '');
        $serviceRow .= '<tr><td>' . $serviceSrNo . '</td>' . invoiceDescriptionCell($description) . '<td>' . convertcash($serviceAmountValue, "") . '/-</td></tr>';
        $serviceSrNo++;
    }
}

// Tax logic
$taxHtml = '';
if (!empty($tax_type) && is_numeric($ST) && (float)$ST > 0) {
    if ($tax_type === "IGST") {
        $taxHtml = '<tr><td colspan="2" style="text-align:right">IGST @ 18%</td><td>' . convertcash($ST, "") . '/-</td></tr>';
    } elseif ($tax_type === "CGST_SGST") {
        $halfTax = (float)$ST / 2;
        $taxHtml .= '<tr><td colspan="2" style="text-align:right">CGST @ 9%</td><td>' . convertcash($halfTax, "") . '/-</td></tr>';
        $taxHtml .= '<tr><td colspan="2" style="text-align:right">SGST @ 9%</td><td>' . convertcash($halfTax, "") . '/-</td></tr>';
    }
}

// Main Table
$html = '
<table border="1" cellspacing="0" cellpadding="4">
<tr>
    <td height="100">TO - <br/> 
        <b>' . $customName[0] . '</b><br/>' . $customerAddress . 
        ($invoiceDetails['firm_id'] == 34 ? '<br/>GSTIN: ' . $customergst : '') . 
    '</td>
    <td style="vertical-align:top; position:relative; padding:0;"><div style="padding:10px;"> INVOICE NO: ' . $abbrevation . '/' . $newInvoice . '</div><hr style="border:1px solid #000; margin:0; width:100%;"/><div style="position:absolute; bottom:5px; left:10px;">DATE: ' . date("d.m.Y", strtotime($quotation_date)) . '</div></td>
</tr>
<tr><td colspan="3"><b>' . 
    ($invoiceDetails['firm_id'] == 34 
        ? 'HSN / SAC</b> : 998311' 
        : 'CONSULTATION FEES</b> : Management System Services') . 
'</td></tr>
</table>

<table border="1" cellspacing="0" cellpadding="4">
<tr><th width="5%">Sr.</th><th width="60%">Description</th><th width="35%">Amount in Rs.</th></tr>
' . $serviceRow . '
<tr><td colspan="2" style="text-align:right">Net Price</td><td>' . convertcash($net_price, "") . '/-</td></tr>
' . $taxHtml . '
<tr><td colspan="2" style="text-align:right"><b>Final Amount</b></td><td>' . convertcash($total_amt, "") . '/-</td></tr>
<tr><td colspan="3"><b>Amount In Word : ' . convertToWord($total_amt) . '</b></td></tr>
<tr>
    <td colspan="3">
        <b>NOTE-</b>
        <ol>
            <li>Please issue Payment in favor of ' . $firmName . '</li>
            <li>' . $firmName . ' is not accepting Payments by Cash</li>
            <li>PAN Number : ' . $firm_pan_no . '</li>
        </ol>
    </td>
</tr>
</table>

<table border="1" cellspacing="0" cellpadding="6" width="100%">
<tr>
    <td width="50%" valign="top"><b>BANK ACCOUNT DETAILS:</b><br/>
        Bank Name: ' . $bank_name . ',<br/>
        Address: ' . $bank_address . '<br/>
        Current account No.- ' . $bank_account_no . '<br/>
        IFSC code – ' . $ifsc_code . '
    </td>
    <td width="50%" align="right" valign="top">
        ' . $firmSignHtml . '
        Authorized Signatory
    </td>
</tr>
</table><br/>';

// Extra Services for firm_id = 34
if ($invoiceDetails['firm_id'] == 34) {
    $html .= '<br><br>
<table width="100%" style="font-size:10pt; font-family:dejavusans;">
<tr>
    <td colspan="2" align="center" style="color:#0066cc; font-weight:bold; font-style:italic; font-size:12pt;">
        “ <u>WE ARE PROVIDING FOLLOWING SERVICES AND COMPLIANCES</u> ”
    </td>
</tr>
<tr>
    <td width="50%" valign="top">
        <ul style="margin:0; padding-left:15px;">
            <li>IATF 16949 Certification</li>
            <li>ISO 9001 Certification</li>
            <li>ISO 14001 Certification</li>
            <li>ISO 45001 Certification</li>
            <li>AS 9100 Certification</li>
        </ul>
    </td>
    <td width="50%" valign="top">
        <ul style="margin:0; padding-left:15px;">
            <li>Factory License compliance as Per Act 1948</li>
            <li>Management System software</li>
            <li>FSMS Certification</li>
            <li>HACCP Certification</li>
            <li>CE Mark</li>
        </ul>
    </td>
</tr>
</table>';
}

// Output
$pdf->writeHTML($html, true, false, true, false, '');

// Clean all output buffers before outputting PDF
while (ob_get_level() > 0) {
    ob_end_clean();
}

$pdf->Output('invoice.pdf', 'I');
exit;



function convertcash($num, $currency) {
    if ($num === "" || $num === null) {
        $num = 0;
    }
    $cleanNum = str_replace(',', '', (string)$num);
    if (!is_numeric($cleanNum)) {
        $cleanNum = 0;
    }
    $normalized = number_format((float) $cleanNum, 2, '.', '');
    list($intPart, $decPart) = explode('.', $normalized);

    $negative = strpos($intPart, '-') === 0;
    $intPart = ltrim($intPart, '-');

    if (strlen($intPart) > 3) {
        $lastThree = substr($intPart, -3);
        $rest = substr($intPart, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $intPart = $rest . ',' . $lastThree;
    }

    if ($negative) {
        $intPart = '-' . $intPart;
    }

    return $currency . $intPart . '.' . $decPart;
}

function invoiceDescriptionCell($description) {
    $description = trim($description);
    $length = strlen($description);
    $fontSize = 10;

    if ($length > 160) {
        $fontSize = 7.5;
    } elseif ($length > 100) {
        $fontSize = 8.5;
    } elseif ($length > 60) {
        $fontSize = 9;
    }

    return '<td style="font-size:' . $fontSize . 'pt; line-height:1.15; vertical-align:top;">' .
            nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')) .
            '</td>';
}

function convertToWord($number) {
    if ($number === "" || $number === null || !is_numeric($number)) {
        $number = 0;
    }
    $words = array('0' => '', '1' => 'One', '2' => 'Two',
        '3' => 'Three', '4' => 'Four', '5' => 'Five', '6' => 'Six',
        '7' => 'Seven', '8' => 'Eight', '9' => 'Nine',
        '10' => 'Ten', '11' => 'Eleven', '12' => 'Twelve',
        '13' => 'Thirteen', '14' => 'Fourteen',
        '15' => 'Fifteen', '16' => 'Sixteen', '17' => 'Seventeen',
        '18' => 'Eighteen', '19' => 'Nineteen', '20' => 'Twenty',
        '30' => 'Thirty', '40' => 'Forty', '50' => 'Fifty',
        '60' => 'Sixty', '70' => 'Seventy',
        '80' => 'Eighty', '90' => 'Ninety');
    $digits = array('', 'Hundred', 'Thousand', 'Lakh', 'Crore');
    $formatted = number_format((float) $number, 2, '.', '');
    $parts = explode('.', $formatted);
    $no = (int) $parts[0];
    $point = (int) $parts[1];

    if ($no == 0) {
        $result = 'Zero';
    } else {
        $digits_1 = strlen($no);
        $i = 0;
        $str = array();
        while ($i < $digits_1) {
            $divider = ($i == 2) ? 10 : 100;
            $number = floor($no % $divider);
            $no = floor($no / $divider);
            $i += ($divider == 10) ? 1 : 2;
            if ($number) {
                $plural = (($counter = count($str)) && $number > 9) ? 's' : null;
                $hundred = ($counter == 1 && $str[0]) ? ' and ' : null;
                $str[] = ($number < 21) ? $words[$number] .
                        " " . $digits[$counter] . $plural . " " . $hundred :
                        $words[floor($number / 10) * 10]
                        . " " . $words[$number % 10] . " "
                        . $digits[$counter] . $plural . " " . $hundred;
            } else {
                $str[] = null;
            }
        }
        $str = array_reverse($str);
        $result = trim(implode('', $str));
    }

    $paiseWords = '';
    if ($point > 0) {
        if ($point < 21) {
            $paiseWords = $words[$point];
        } else {
            $paiseWords = trim($words[floor($point / 10) * 10] . " " . $words[$point % 10]);
        }
    }

    $output = $result . " Rupees";
    if ($paiseWords !== '') {
        $output .= " and " . $paiseWords . " Paise";
    }
    return trim($output) . " Only";
}
