<!--<script src="//ajax.googleapis.com/ajax/libs/jqueryui/1.10.4/jquery-ui.min.js"></script>-->
<div id="wrapper" class="active">
    <!-- Sidebar -->
    <!-- Sidebar -->
    <?php
    $pageIdentifier = "Working Page";
    date_default_timezone_set('Asia/Kolkata');
    include_once './header.php';
    include_once './dbConnect.php';
    require_once __DIR__ . '/include/client_visits.php';

    $listOfCustomers = array();
    $allAuditorList = array();
    $consultant = array();
    $allCert = array();
    $runningMonthDt = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
    $runningMonthYm = $runningMonthDt->format('Y-m');
    $runningMonthLabel = $runningMonthDt->format('F Y');

    if (isset($_SESSION['username']) && isset($_SESSION['role'])) {
        $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ UNCOMMITTED ;');

        $allCustomers = "SELECT distinct 
                            cd.customer_id, 
                            cd.company_name, 
                            cd.contact_no, 
                            s.service_type, 
                            s.cert_body, 
                            s.audit_type, 
                            s.consultant, 
                            s.auditor, 
                            s.audit_date, 
                            s.service_id, 
                            s.priorty, 
                            cd.comments,
                            DATEDIFF(CURDATE(), s.audit_date) as DateDiff
                        FROM customer_details cd 
                        JOIN services s ON cd.customer_id = s.customer_id 
                        WHERE s.add_service_to = 'Under Working' 
                          AND (s.service_type != 'MPCB' AND s.service_type != 'NSIC') 
                          AND s.service_id = (SELECT MAX(tmp.service_id) FROM services tmp WHERE tmp.customer_id = cd.customer_id) 
                          AND s.is_delete <> 'Y' 
                        ORDER BY ISNULL(s.audit_date), s.audit_date ASC, ISNULL(s.priorty), s.priorty ASC";
        $statement = $db->prepare($allCustomers);
        $statement->execute();
        $listOfCustomers = $statement->fetchAll(PDO::FETCH_ASSOC);

        $projectVisitsMap = fetchVisitsForProjects($db, $listOfCustomers);
        foreach ($listOfCustomers as &$customer) {
            $visitSummary = summarizeProjectRowVisits(
                $projectVisitsMap,
                (int)($customer['customer_id'] ?? 0),
                (int)($customer['service_id'] ?? 0),
                $runningMonthYm
            );
            $customer['total_visits'] = $visitSummary['total_visits'];
            $customer['total_visit_count'] = $visitSummary['total_count'];
            $customer['this_month_visits'] = $visitSummary['month_visits'];
            $customer['this_month_visit_count'] = $visitSummary['month_count'];
        }
        unset($customer);

        $allAuditor = "SELECT * FROM auditors";
        $statement = $db->prepare($allAuditor);
        $statement->execute();
        $allAuditorList = $statement->fetchAll();

        $allConsultant = "SELECT * FROM consultant";
        $statement = $db->prepare($allConsultant);
        $statement->execute();
        $consultant = $statement->fetchAll();

        $allCertBody = "SELECT * FROM cert_body";
        $statement = $db->prepare($allCertBody);
        $statement->execute();
        $allCert = $statement->fetchAll();
//        print_r($listOfCustomers);
    }
    ?>
    <!-- Page content -->
    <div id="page-content-wrapper">
        <div class="page-content inset">
            <div class="container" style="margin-top: 20px;padding-left:0px;">
                <div class="row" style="margin:5px;padding:5px;padding-top:10px; padding-left:20px; ">                             

                    <div class="col-sm-1"><a class="btn btn-info filterBtn"><i class="fa fa-filter "></i></a></div>                            
                    <div class="col-sm-2 float-label-control custom-float-label-control">
                        <select name="cert-body" class="form-control cert-body" id="cert-body">
                            <option value="">Select Cert Body</option>
                            <?php foreach ($allCert as $crt) { ?>
                                <option value="<?php echo $crt['cert'] ?>"><?php echo $crt['cert'] ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-sm-2 float-label-control custom-float-label-control">
                        <select name="work-consultant" class="form-control work-consultant" id="work-consultant">
                            <option value="">Select Consultant</option>
                            <?php foreach ($consultant as $consult) { ?>
                                <option value="<?php echo $consult["consultant_name"] ?>" ><?php echo $consult["consultant_name"] ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </div>
                <!--                <div class="row">
                                    <div class="col-sm-12 main_content" style="">-->
                <!--                <div class="row" style="margin:5px;padding:5px;padding-top:10px; padding-left:20px; ">
                                    
                                </div>-->
                <!--                    </div>
                                </div>-->
                <div class="row clearfix" style="margin-top:  ">
                    <div class="col-md-12 table-responsive" style="padding-left:5px; padding-right:5px">
                        <table class="table table-bordered table-hover table-sortable table-striped" id="table_working_details">
                            <thead>
                                <tr>
                                    <th class="">
                                        <small><a>Priori</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Client</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Ser. Type</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Cert Body</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Auditor</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Audit Date</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Consultant</a></small>
                                    </th>
                                    <th class="text-center">
                                        <small><a>Total Visit</a></small>
                                    </th>
                                    <th class="text-center">
                                        <small><a>This Month Visit</a></small>
                                    </th>
                                    <th class="">
                                        <small><a>Comments</a></small>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $count = 0;
                                foreach ($listOfCustomers as $customer) {
                                    $count = $count + 1;
                                    $diff = $customer['DateDiff'];
                                    ?>
                                    <tr id='addr0' >
                                        <td data-name="mail" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <div class="table-edit-control">
                                                <select  class="workingPriority" id="workingPriority" name="workingPriority" data-custome="<?php echo $customer["customer_id"]; ?>" data-service="<?php echo $customer["service_id"] ?>" >
                                                    <option value="<?php
                                                    if (isset($customer["priorty"])) {
                                                        echo $customer["priorty"];
                                                    } else {
                                                        echo "";
                                                    }
                                                    ?>" ><?php
                                                                if (isset($customer["priorty"]) && !empty($customer["priorty"])) {
                                                                    echo $customer["priorty"];
                                                                } else {
                                                                    echo "Select";
                                                                }
                                                                ?> </option>
                                                    <option value="1" >1</option>
                                                    <option value="2" >2</option>
                                                    <option value="3" >3</option>
                                                    <option value="4" >4</option>
                                                    <option value="5" >5</option>
                                                </select>
                                                <!--<input type="text" class="dalyConsult" data-custome="<?php echo $customer["customer_id"]; ?>" data-service="<?php echo $customer["service_id"] ?>" value="<?php echo $customer["priorty"]; ?>">-->
                                            </div>
                                        </td>
                                        <td class="customerAccount" data-id="<?php echo $customer['customer_id'] ?>" data-name="mail" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <small><a data-id="<?php echo $customer['customer_id'] ?>" class="customerAccount"><?php echo $customer['company_name'] ?></a></small>
                                        </td>
                                        <td class=""  data-name="desc" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <small><span><?php echo $customer['consultant']; ?>~</span><?php echo $customer['service_type'] ?></small>
                                        </td>
                                        <td class="" data-name="sel" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <small><?php echo $customer['cert_body'] ?></small>
                                        </td>
                                        <td data-name="mail" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <div class="table-edit-control">
                                                <select  class="workingAuditor" id="workingAuditor" name="workingAuditor" data-custome="<?php echo $customer["customer_id"]; ?>" data-service="<?php echo $customer["service_id"] ?>" >
                                                    <option value="<?php
                                                    if (isset($customer['auditor'])) {
                                                        echo $customer['auditor'];
                                                    } else {
                                                        echo "";
                                                    }
                                                    ?>" ><?php
                                                                if (isset($customer['auditor']) && !empty($customer['auditor'])) {
                                                                    echo $customer['auditor'];
                                                                } else {
                                                                    echo "Select";
                                                                }
                                                                ?> </option>
                                                    <option value="" >Select</option>
                                                    <?php foreach ($allAuditorList as $auditor) { ?>
                                                        <option value="<?php echo $auditor["auditor_name"] ?>" ><?php echo $auditor["auditor_name"] ?></option>
                                                    <?php } ?>
                                                </select>
                                            </div>
                                        </td>
                                        <td style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <div class="table-edit-control">                                                                
                                                <small><input type="text" class="workingAuditDate" name="workingAuditDate" data-custome="<?php echo $customer["customer_id"]; ?>" data-service="<?php echo $customer["service_id"] ?>"  value="<?php echo simpleDateConversion($customer['audit_date']); ?>" placeholder="" ></small>
                                            </div>
                                            <!--<small><span><?php // echo getFlatDate($customer['next_service_date']); ?>~</span><?php // echo simpleDateConversion($customer['certification_date']); ?></small>-->
                                        </td>
                                        <td data-name="mail" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <div class="table-edit-control">                                                        
                                                <select  class="workingConsultant" id="workingConsultant" name="workingConsultant" data-custome="<?php echo $customer["customer_id"]; ?>" data-service="<?php echo $customer["service_id"] ?>" >
                                                    <option value="<?php
                                                    if (isset($customer['consultant'])) {
                                                        echo $customer['consultant'];
                                                    } else {
                                                        echo "";
                                                    }
                                                    ?>" ><?php
                                                                if (isset($customer['consultant']) && !empty($customer['consultant'])) {
                                                                    echo $customer['consultant'];
                                                                } else {
                                                                    echo "Select";
                                                                }
                                                                ?> </option>
                                                    <option value="" >Select</option>
                                                    <?php foreach ($consultant as $consult) { ?>
                                                        <option value="<?php echo $consult["consultant_name"] ?>" ><?php echo $consult["consultant_name"] ?></option>
                                                    <?php } ?>
                                                </select>
                                            </div>
                                        </td>
                                        <?php
                                        $totalVisitCount = (int)($customer['total_visit_count'] ?? 0);
                                        $thisMonthVisitCount = (int)($customer['this_month_visit_count'] ?? 0);
                                        $totalVisitsJson = htmlspecialchars(json_encode($customer['total_visits'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                                        $thisMonthVisitsJson = htmlspecialchars(json_encode($customer['this_month_visits'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                                        $visitClientName = htmlspecialchars((string)($customer['company_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $visitServiceType = htmlspecialchars((string)($customer['service_type'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <td class="text-center" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; vertical-align: middle;">
                                            <button type="button"
                                                    class="working-visit-btn working-total-visit-btn<?php echo $totalVisitCount > 0 ? ' has-visits' : ''; ?>"
                                                    data-client-name="<?php echo $visitClientName; ?>"
                                                    data-service-type="<?php echo $visitServiceType; ?>"
                                                    data-visit-scope="Overall Total Visits"
                                                    data-visits="<?php echo $totalVisitsJson; ?>"
                                                    title="Click to view total APK visits"><?php echo $totalVisitCount; ?></button>
                                        </td>
                                        <td class="text-center" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; vertical-align: middle;">
                                            <button type="button"
                                                    class="working-visit-btn working-month-visit-btn<?php echo $thisMonthVisitCount > 0 ? ' has-visits' : ''; ?>"
                                                    data-client-name="<?php echo $visitClientName; ?>"
                                                    data-service-type="<?php echo $visitServiceType; ?>"
                                                    data-visit-scope="This Month (<?php echo htmlspecialchars($runningMonthLabel, ENT_QUOTES, 'UTF-8'); ?>)"
                                                    data-visits="<?php echo $thisMonthVisitsJson; ?>"
                                                    title="Click to view <?php echo htmlspecialchars($runningMonthLabel, ENT_QUOTES, 'UTF-8'); ?> APK visits"><?php echo $thisMonthVisitCount; ?></button>
                                        </td>
                                        <td data-name="sel" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff;">
                                            <div class="table-edit-control">                                                                
                                                <textarea data-row-id="" rows="3" id="autosavecomments" class="autosavecomments saveChanges customComments" data-row="<?php echo $customer['customer_id'] ?>" name="payComments" value="" placeholder="" ><?php if (isset($customer['comments'])) echo $customer['comments'] ?></textarea>
                                            </div>
                                            <!--<small><?php echo nl2br($customer['comments']); ?></small>-->
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php include_once 'service_detail_common.php' ?>
    </div>

</div>

<style>
    .working-visit-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 40px;
        height: 26px;
        padding: 0 9px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 700;
        color: #64748b;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .working-visit-btn:hover {
        background: #eff6ff;
        border-color: #3b82f6;
    }
    .working-total-visit-btn.has-visits {
        background: #eff6ff;
        border-color: #93c5fd;
        color: #1d4ed8;
    }
    .working-month-visit-btn.has-visits {
        background: #ecfdf5;
        border-color: #6ee7b7;
        color: #047857;
    }
</style>

<!-- Working Visit History Modal -->
<div class="modal fade" id="workingVisitHistoryModal" tabindex="-1" role="dialog" aria-labelledby="workingVisitHistoryModalTitle" aria-hidden="true">
    <div class="modal-dialog" role="document" style="max-width: 680px; margin-top: 60px;">
        <div class="modal-content" style="border-radius: 10px; overflow: hidden; border: 1px solid #cbd5e1; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.2);">
            <div class="modal-header" style="background: linear-gradient(135deg, #0d4d8b, #1d4ed8); color: #ffffff; padding: 14px 18px;">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: #ffffff; opacity: 0.9; font-size: 22px;">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="workingVisitHistoryModalTitle" style="font-weight: 700; font-size: 15px; margin: 0;">
                    <i class="fa fa-map-marker"></i> Visit History
                </h4>
            </div>
            <div class="modal-body" style="padding: 18px; background: #ffffff;">
                <div id="workingVisitHistorySubtitle" style="font-size: 12.5px; color: #475569; margin-bottom: 12px; font-weight: 600;"></div>
                <div id="workingVisitHistoryBody"></div>
            </div>
            <div class="modal-footer" style="padding: 10px 18px; background: #f8fafc; border-top: 1px solid #e2e8f0;">
                <button type="button" class="btn btn-default" data-dismiss="modal" style="font-size: 12.5px; font-weight: 600;">Close</button>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">

    $.fn.dataTable.ext.search.push(
            function (settings, data, dataIndex) {
                var certification = $(".cert-body").val();
                var consultant = $(".work-consultant").val();
//                    alert(certification);
//                    var toDate = $(".filterToDate").val();
                var iscertification = false;
                var isconsultant = false;
//                    var isToDate = false;
                //            alert(serviceType);
                if (certification == "" && consultant == "") {
                    return true;
                }

                if (certification != "") {
//                        alert(certification);
                    var certificationStr = data[3] || ""; // use data for the age column
                    //            alert(servieTypeStr);
                    if (certificationStr.toUpperCase().trim() == certification.toUpperCase().trim()) {
                        //                alert("test");
                        iscertification = true;
                    }
                } else {
                    iscertification = true;
                }

                if (consultant != "") {
//                        alert("test");
                    var consultantStr = data[2] || "";
//                        alert(consultantStr);
                    var dateSplit = consultantStr.split("~");// use data for the age column
//                                    alert(dateSplit[0]);
//                        alert(consultant);
                    if (dateSplit[0].toUpperCase().trim() == consultant.toUpperCase().trim()) {
                        //                alert("test");
                        isconsultant = true;
                    }
                } else {
                    isconsultant = true;
                }

                finalResult = (iscertification && isconsultant);
                return finalResult;
            }
    );

    $(function () {
        $(document).on('focus', ".workingAuditDate", function () {
            if ($(this).hasClass('hasDatepicker') === false) {
                $(this).datepicker({
                    minDate: '-100Y',
                    maxDate: '+100Y',
                    changeYear: true,
                    changeMonth: true,
                    yearRange: "-20:+100",
                    dateFormat: 'dd.mm.yy',
                    autoclose: true
                });
            }
        });
    });

    $("#menu-toggle").click(function (e) {
        e.preventDefault();
        $("#wrapper").toggleClass("active");
        $(".container").toggleClass("active");
//                 $('.dataTable').resize();
//                alert("after");
        table.draw();
    });


    var table = $('#table_working_details').DataTable({
//            "autoWidth":false,
//            "scrollY": "450px",
        "sScrollX": "100%",
        "scrollY": '70vh',
        "scrollCollapse": true,
        "paging": false,
        "ordering": false,
        "columnDefs": [
            {
                "width": "6%",
                "targets": 0
            },
            {
                "width": "12%",
                "targets": 1
            },
            {
                "width": "6%",
                "targets": 2
            },
            {
                "width": "6%",
                "targets": 3
            },
            {
                "width": "10%",
                "targets": 4
            },
            {
                "width": "7%",
                "targets": 5
            },
            {
                "width": "9%",
                "targets": 6
            },
            {
                "width": "7%",
                "targets": 7
            },
            {
                "width": "8%",
                "targets": 8
            },
            {
                "width": "29%",
                "targets": 9
            }
        ]
                //        "paging":         false
    });

    table.columns.adjust().draw();

    $(document).ready(function () {

        $(".year").keypress(function (e) {
//                alert($(".month-name").val());
            $month = $(".month-name").val();
            $year = $(".year").val();
            if (e.which == 13) {
                if ($month == "" || $year == "") {
                    alert("Please select Month and Year Value");
                } else {
                    $.ajax({
                        url: "addWorkingDetails.php",
                        type: "GET",
                        dataType: 'JSON',
                        data: {
                            month: $month,
                            year: $year,
                        },
                        error: function (xhr, status, error) {
                            alert("There seems to be issue saving data!");
                        },
                        success: function (data) {
//                            alert(data);
                            $('.month-work-table-data').empty();
                            for (var key in data) {
//                        alert(data[i]['invoice_date']);
//                        if (data[0][key]['invoice_date'] == '0000-00-00')
//                            var dateVal = "";
//                        else
//                            var dateVal = moment(data[0][key]['invoice_date']).format('DD.MM.YYYY');
                                if (data[key]['day01'] == null) {
                                    var day01 = "";
                                } else {
                                    var day01 = data[key]['day01'];
                                }
                                if (data[key]['day02'] == null) {
                                    var day02 = "";
                                } else {
                                    var day02 = data[key]['day02'];
                                }
                                if (data[key]['day03'] == null) {
                                    var day03 = "";
                                } else {
                                    var day03 = data[key]['day03'];
                                }
                                if (data[key]['day04'] == null) {
                                    var day04 = "";
                                } else {
                                    var day04 = data[key]['day04'];
                                }
                                if (data[key]['day05'] == null) {
                                    var day05 = "";
                                } else {
                                    var day05 = data[key]['day05'];
                                }
                                if (data[key]['day06'] == null) {
                                    var day06 = "";
                                } else {
                                    var day06 = data[key]['day06'];
                                }
                                if (data[key]['day07'] == null) {
                                    var day07 = "";
                                } else {
                                    var day07 = data[key]['day07'];
                                }
                                if (data[key]['day08'] == null) {
                                    var day08 = "";
                                } else {
                                    var day08 = data[key]['day08'];
                                }
                                if (data[key]['day09'] == null) {
                                    var day09 = "";
                                } else {
                                    var day09 = data[key]['day09'];
                                }
                                if (data[key]['day10'] == null) {
                                    var day10 = "";
                                } else {
                                    var day10 = data[key]['day10'];
                                }
                                if (data[key]['day11'] == null) {
                                    var day11 = "";
                                } else {
                                    var day11 = data[key]['day10'];
                                }
                                if (data[key]['day12'] == null) {
                                    var day12 = "";
                                } else {
                                    var day12 = data[key]['day12'];
                                }
                                if (data[key]['day13'] == null) {
                                    var day13 = "";
                                } else {
                                    var day13 = data[key]['day13'];
                                }
                                if (data[key]['day14'] == null) {
                                    var day14 = "";
                                } else {
                                    var day14 = data[key]['day14'];
                                }
                                if (data[key]['day15'] == null) {
                                    var day15 = "";
                                } else {
                                    var day15 = data[key]['day15'];
                                }
                                if (data[key]['day16'] == null) {
                                    var day16 = "";
                                } else {
                                    var day16 = data[key]['day16'];
                                }
                                if (data[key]['day17'] == null) {
                                    var day17 = "";
                                } else {
                                    var day17 = data[key]['day17'];
                                }
                                if (data[key]['day18'] == null) {
                                    var day18 = "";
                                } else {
                                    var day18 = data[key]['day18'];
                                }
                                if (data[key]['day19'] == null) {
                                    var day19 = "";
                                } else {
                                    var day19 = data[key]['day19'];
                                }
                                if (data[key]['day20'] == null) {
                                    var day20 = "";
                                } else {
                                    var day20 = data[key]['day20'];
                                }
                                if (data[key]['day21'] == null) {
                                    var day21 = "";
                                } else {
                                    var day21 = data[key]['day21'];
                                }
                                if (data[key]['day22'] == null) {
                                    var day22 = "";
                                } else {
                                    var day22 = data[key]['day22'];
                                }
                                if (data[key]['day23'] == null) {
                                    var day23 = "";
                                } else {
                                    var day23 = data[key]['day23'];
                                }
                                if (data[key]['day24'] == null) {
                                    var day24 = "";
                                } else {
                                    var day24 = data[key]['day24'];
                                }
                                if (data[key]['day25'] == null) {
                                    var day25 = "";
                                } else {
                                    var day25 = data[key]['day25'];
                                }
                                if (data[key]['day26'] == null) {
                                    var day26 = "";
                                } else {
                                    var day26 = data[key]['day26'];
                                }
                                if (data[key]['day27'] == null) {
                                    var day27 = "";
                                } else {
                                    var day27 = data[key]['day27'];
                                }
                                if (data[key]['day28'] == null) {
                                    var day28 = "";
                                } else {
                                    var day28 = data[key]['day28'];
                                }
                                if (data[key]['day29'] == null) {
                                    var day29 = "";
                                } else {
                                    var day29 = data[key]['day29'];
                                }
                                if (data[key]['day30'] == null) {
                                    var day30 = "";
                                } else {
                                    var day30 = data[key]['day30'];
                                }
                                if (data[key]['day31'] == null) {
                                    var day31 = "";
                                } else {
                                    var day31 = data[key]['day31'];
                                }
                                $('.month-work-table-data').append('<tr><td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + data[key]['company_name'] + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + data[key]['service_type'] + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + data[key]['cert_body'] + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + data[key]['auditor'] + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + moment(data[key]['audit_date']).format('DD.MM.YYYY') + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + data[key]['consultant'] + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day01 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day02 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day03 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day04 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day05 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day06 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day07 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day08 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day09 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day10 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day11 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day12 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day13 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day14 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day15 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day16 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day17 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day18 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day19 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day20 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day21 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day22 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day23 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day24 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day25 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day26 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day27 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day28 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day29 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day30 + '</small></td>\n\
                                                    <td data-name="name" style="border-top: 1px solid #ffffff; border-right: 1px solid #ffffff; border-left: 1px solid #ffffff"><small>' + day31 + '</small></td>\n\</tr>');
                            }
                            $("#month-working").modal('show');
//                    (moment(object[0]['start_time']).format('DD-MMM-YYYY'))
//                    $('.serviceDate').val(data['next_service_date']);
//                    $('.serviceDate').val(moment(data['next_service_date']).format('DD.MM.YYYY'));
//                    $('.nextService').val(data['next_service_type']);
                        }
                    });
                }
            }
        });

        $('.cert-body, .work-consultant').change(function () {
            var certificationBody = $(".cert-body").val();
            var consultant = $(".work-consultant").val();

            //            alert("t");
            table.draw();
        });

        $(".workingAuditDate").change(function () {
            $customerid = $(this).attr('data-custome');
            $serviceid = $(this).attr('data-service');
            $auditdate = $(this).val();
            $.ajax({
                url: "addWorkingDetails.php",
                type: "GET",
//                    dataType: 'JSON',
                data: {
                    auditDateData: $auditdate,
                    auditCustomerData: $customerid,
                    auditServiceData: $serviceid,
                },
                error: function (xhr, status, error) {
                    alert("There seems to be issue saving data!");
                },
                success: function (data) {
//                        alert(data);
//                    (moment(object[0]['start_time']).format('DD-MMM-YYYY'))
//                    $('.serviceDate').val(data['next_service_date']);
//                    $('.serviceDate').val(moment(data['next_service_date']).format('DD.MM.YYYY'));
//                    $('.nextService').val(data['next_service_type']);
                }
            });
        });

        $(".workingPriority").change(function () {
            $customerid = $(this).attr('data-custome');
            $serviceid = $(this).attr('data-service');
            $priority = $(this).val();

            $.ajax({
                url: "addWorkingDetails.php",
                type: "GET",
//                    dataType: 'JSON',
                data: {
                    data_priority: $priority,
                    data_customerId: $customerid,
                    data_serviceId: $serviceid,
                },
                error: function (xhr, status, error) {
                    alert("There seems to be issue saving data!");
                },
                success: function (data) {
//                        alert(data);
//                    (moment(object[0]['start_time']).format('DD-MMM-YYYY'))
//                    $('.serviceDate').val(data['next_service_date']);
//                    $('.serviceDate').val(moment(data['next_service_date']).format('DD.MM.YYYY'));
//                    $('.nextService').val(data['next_service_type']);
                }
            });
        });

        $(".workingAuditor").change(function () {
//                alert($(this).attr('data-custome'));
            $customerid = $(this).attr('data-custome');
            $serviceid = $(this).attr('data-service');
            $auditor = $(this).val();
            $.ajax({
                url: "addWorkingDetails.php",
                type: "GET",
//                    dataType: 'JSON',
                data: {
                    dataAuditor: $auditor,
                    dataCustomerId: $customerid,
                    dataServiceId: $serviceid,
                },
                error: function (xhr, status, error) {
                    alert("There seems to be issue saving data!");
                },
                success: function (data) {
//                        alert(data);
//                    (moment(object[0]['start_time']).format('DD-MMM-YYYY'))
//                    $('.serviceDate').val(data['next_service_date']);
//                    $('.serviceDate').val(moment(data['next_service_date']).format('DD.MM.YYYY'));
//                    $('.nextService').val(data['next_service_type']);
                }
            });
        });

        $(".workingConsultant").change(function () {
            $customerid = $(this).attr('data-custome');
            $serviceid = $(this).attr('data-service');
            $consultant = $(this).val();
            $.ajax({
                url: "addWorkingDetails.php",
                type: "GET",
//                    dataType: 'JSON',
                data: {
                    dataConsultant: $consultant,
                    dataCustomer_Id: $customerid,
                    dataService_Id: $serviceid,
                },
                error: function (xhr, status, error) {
                    alert("There seems to be issue saving data!");
                },
                success: function (data) {
//                        alert(data);
//                    (moment(object[0]['start_time']).format('DD-MMM-YYYY'))
//                    $('.serviceDate').val(data['next_service_date']);
//                    $('.serviceDate').val(moment(data['next_service_date']).format('DD.MM.YYYY'));
//                    $('.nextService').val(data['next_service_type']);
                }
            });
        });

        $(document).on('click', '.working-visit-btn', function () {
            var $btn = $(this);
            var clientName = $btn.attr('data-client-name') || 'Client';
            var serviceType = $btn.attr('data-service-type') || '';
            var visitScope = $btn.attr('data-visit-scope') || 'Visit History';
            var visits = [];
            try {
                visits = JSON.parse($btn.attr('data-visits') || '[]');
            } catch (err) {
                visits = [];
            }

            function escVisitHtml(val) {
                return $('<div>').text(val == null ? '' : String(val)).html();
            }

            var headerLabel = clientName + (serviceType ? ' (' + serviceType + ')' : '');
            $('#workingVisitHistoryModalTitle').html('<i class="fa fa-map-marker"></i> ' + escVisitHtml(headerLabel) + ' — ' + escVisitHtml(visitScope) + ' (' + visits.length + ')');
            $('#workingVisitHistorySubtitle').text(visitScope + ' recorded for ' + headerLabel);

            if (!visits.length) {
                $('#workingVisitHistoryBody').html('<div style="padding: 18px; text-align: center; color: #64748b; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">No APK visits recorded for ' + escVisitHtml(visitScope) + '.</div>');
            } else {
                var rowsHtml = '<div class="table-responsive"><table class="table table-bordered table-hover" style="margin: 0; font-size: 12px;">' +
                    '<thead><tr style="background: #f8fafc;">' +
                    '<th style="width: 44px; text-align: center;">#</th>' +
                    '<th style="width: 110px;">Date</th>' +
                    '<th style="width: 90px;">Time</th>' +
                    '<th style="width: 90px;">Stage</th>' +
                    '<th style="width: 150px;">Visited By</th>' +
                    '<th>Location / Address</th>' +
                    '</tr></thead><tbody>';
                for (var i = 0; i < visits.length; i++) {
                    var v = visits[i];
                    var roleText = v.visitor_role ? ' <small style="color:#64748b;">(' + escVisitHtml(v.visitor_role) + ')</small>' : '';
                    rowsHtml += '<tr>' +
                        '<td style="text-align:center; font-weight:600;">' + (i + 1) + '</td>' +
                        '<td><strong>' + escVisitHtml(v.date || '--') + '</strong></td>' +
                        '<td style="color:#1d4ed8; font-weight:700;">' + escVisitHtml(v.time || '--') + '</td>' +
                        '<td>' + escVisitHtml(v.service_type || '--') + '</td>' +
                        '<td><strong>' + escVisitHtml(v.visited_by || '--') + '</strong>' + roleText + '</td>' +
                        '<td>' + escVisitHtml(v.address || '--') + '</td>' +
                        '</tr>';
                }
                rowsHtml += '</tbody></table></div>';
                $('#workingVisitHistoryBody').html(rowsHtml);
            }

            $('#workingVisitHistoryModal').modal('show');
        });

        // scroll down the textarea at bottom on page load 
        $(".autosavecomments").animate({scrollTop: $('.autosavecomments').prop("scrollHeight")}, 1000);

        $('.customComments').change(function (e) {
//            alert($(this).val());
            var colVal = $(this).val();
//            $customer = $(this).attr('data-row');
            $.ajax({
                url: "addCustomerDetails.php",
                type: "GET",
                dataType: 'JSON',
                data: {
                    id: $(this).attr('data-row'),
                    columnName: "comments",
                    columnValue: colVal,
                },
                error: function (xhr, status, error) {
//                    alert("There seems to be issue saving data!");
                },
                success: function (data) {
//                    alert(data); 
//                    (moment(object[0]['start_time']).format('DD-MMM-YYYY'))
//                    $('.serviceDate').val(data['next_service_date']);
//                    $('.serviceDate').val(moment(data['next_service_date']).format('DD.MM.YYYY'));
//                    $('.nextService').val(data['next_service_type']);
                }
            });
//            saveData($(this));
        });

        $('.customComments').bind('keypress', function (e) {
            if (e.keyCode == 13) {
                e.preventDefault();

                var inputVal = $(this).val();
                if (inputVal != "" && inputVal != null)
                    inputVal = $(this).val() + "\n";

                var appendText = "<?php echo date("d.m.Y") . " - " . $_SESSION['abbrevation'] . " - " ?>";
                // Enter pressed... do anything here...
                $(this).val(inputVal + appendText);
            }
        });

        //        $("#menu-toggle").click(function (e) {
        //            e.preventDefault();
        //            $("#wrapper").toggleClass("active");
        //        });

        $('.customerAccount').click(function () {
            var customerID = $(this).attr('data-id');
            var url = 'customerAccountDetails.php'
            var form = $('<form action="' + url + '" method="get">' +
                    '<input type="hidden" name="customerid" value="' + customerID + '" />' +
                    '</form>');
            $('body').append(form);
            form.submit();
        });

        $('.newCustomer').click(function () {
            //            alert('hi');
            $(".addNewCustomer").show();
            $('.newCustomer').hide();
        });

        $('.cancelAdding').click(function () {
            $('.newCustomer').show();
            $(".addNewCustomer").hide();
        });

    });
</script>

<?php
//Close the connection
$statement = null;
$db = null;
?>