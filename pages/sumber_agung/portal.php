<?php
/**
 * Web Portal Customer - Sumber Agung
 * Halaman full-page (tanpa sidebar) untuk customer Sumber Agung
 * melihat data titipan DO, download / preview Packing List dan Surat Jalan.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__, 2);
require_once $rootPath . '/koneksi.php';

// Cek autentikasi login
if (!isset($_SESSION['UserId']) || empty($_SESSION['UserId'])) {
    $_SESSION['error'] = "Silakan login terlebih dahulu untuk mengakses portal.";
    header("Location: /gg_app/login.php");
    exit;
}

$userName = htmlspecialchars($_SESSION['UserName'] ?? 'Customer');
$namaLengkap = htmlspecialchars($_SESSION['NamaLengkap'] ?? $userName);
$theme = strtolower($_SESSION['Theme'] ?? 'primary');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Customer — Sumber Agung</title>
    <link rel="icon" href="/gg_app/dist/img/sumlogo.png" type="image/x-icon">

    <!-- Google Font: Inter / Source Sans Pro -->
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap">

    <!-- AdminLTE & FontAwesome -->
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/dist/css/adminlte.min.css">

    <!-- DataTables -->
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-fixedcolumns/css/fixedColumns.bootstrap4.min.css">

    <!-- SweetAlert2 & Toastr -->
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css">
    <link rel="stylesheet" href="/gg_app/plugins/AdminLTE-3.2.0/plugins/toastr/toastr.min.css">

    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #f1f5f9;
            color: #1e293b;
        }

        /* Navbar Portal */
        .portal-navbar {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 12px 24px;
        }
        .portal-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #ffffff !important;
            text-decoration: none;
        }
        .portal-brand img {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            background: #ffffff;
            padding: 2px;
        }
        .portal-brand-text h1 {
            font-size: 1.15rem;
            font-weight: 700;
            margin: 0;
            line-height: 1.2;
            color: #ffffff;
        }
        .portal-brand-text small {
            font-size: 11px;
            color: #94a3b8;
            font-weight: 400;
        }

        /* Cards & Components */
        .portal-card {
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.04);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .portal-card-header {
            padding: 18px 24px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* Document Badges & Buttons */
        .btn-view-doc {
            background-color: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-weight: 600;
            font-size: 11.5px;
            padding: 5px 10px;
            border-radius: 6px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-view-doc:hover {
            background-color: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
            transform: translateY(-1px);
        }

        .btn-view-doc-green {
            background-color: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-weight: 600;
            font-size: 11.5px;
            padding: 5px 10px;
            border-radius: 6px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-view-doc-green:hover {
            background-color: #059669;
            color: #ffffff;
            border-color: #059669;
            transform: translateY(-1px);
        }

        .table-portal th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 12.5px;
            vertical-align: middle;
            border-top: none;
            white-space: nowrap !important;
        }
        .table-portal td {
            font-size: 13px;
            vertical-align: middle;
            white-space: nowrap;
        }

        @media (min-width: 768px) {
            /* Fixed columns & Sticky Left Styling di Portal (Khusus Layar Desktop) */
            #tablePortal thead th.dtfc-fixed-left {
                background-color: #f8fafc !important;
                z-index: 5 !important;
            }
            #tablePortal tbody td.dtfc-fixed-left {
                background-color: #ffffff !important;
                z-index: 4 !important;
            }
            #tablePortal tbody tr.even td.dtfc-fixed-left {
                background-color: #ffffff !important;
            }
            #tablePortal tbody tr.odd td.dtfc-fixed-left {
                background-color: #fcfcfd !important;
            }
            #tablePortal tbody tr:hover td.dtfc-fixed-left {
                background-color: #f1f5f9 !important;
            }

            /* Garis pembatas di sebelah kanan kolom Tgl DO (kolom ke-3 pada portal) */
            #tablePortal thead th.dtfc-fixed-left:nth-child(3),
            #tablePortal tbody td.dtfc-fixed-left:nth-child(3) {
                box-shadow: 4px 0 6px -3px rgba(0, 0, 0, 0.12);
                border-right: 2px solid #cbd5e1 !important;
            }

            /* Posisi Pagination Tetap di Pojok Kanan Bawah Kartu */
            #tablePortal_wrapper .dataTables_paginate {
                float: right !important;
                text-align: right !important;
                margin: 0 !important;
            }
            #tablePortal_wrapper .dataTables_paginate ul.pagination {
                justify-content: flex-end !important;
                margin: 2px 0 !important;
            }
        }

        /* Optimasi Khusus Perangkat Mobile / Layar HP (< 768px) */
        @media (max-width: 767.98px) {
            .container-fluid {
                padding-left: 10px !important;
                padding-right: 10px !important;
            }
            .portal-navbar {
                padding: 10px 14px !important;
            }
            .portal-brand {
                gap: 8px !important;
            }
            .portal-brand img {
                width: 32px !important;
                height: 32px !important;
            }
            .portal-brand-text h1 {
                font-size: 1rem !important;
            }
            .portal-brand-text small {
                font-size: 9.5px !important;
                display: none; /* Ringkas di HP */
            }
            .hero-banner {
                padding: 16px 18px !important;
                margin-bottom: 14px !important;
                border-radius: 12px !important;
            }
            .hero-banner h2 {
                font-size: 1.25rem !important;
            }
            .portal-card {
                margin-bottom: 14px !important;
                border-radius: 12px !important;
            }
            .portal-card-header {
                padding: 12px 14px !important;
            }
            .portal-card .card-body {
                padding: 12px !important;
            }
            #portalFilterForm .col-sm-12.text-right {
                display: flex !important;
                gap: 6px !important;
                padding-top: 4px;
            }
            #portalFilterForm .btn {
                flex: 1 !important;
            }
            /* Kepadatan & Ukuran Tabel di HP */
            .table-portal th {
                font-size: 11px !important;
                padding: 6px 8px !important;
            }
            .table-portal td {
                font-size: 11.5px !important;
                padding: 6px 8px !important;
            }
            .btn-view-doc, .btn-view-doc-green {
                font-size: 10.5px !important;
                padding: 3px 8px !important;
            }
            .btn-portal-detail {
                font-size: 11px !important;
                padding: 3px 8px !important;
            }
            /* Kontrol DataTables di HP */
            #tablePortal_wrapper .dataTables_length,
            #tablePortal_wrapper .dataTables_filter {
                text-align: left !important;
                margin-bottom: 8px;
            }
            #tablePortal_wrapper .dataTables_filter input {
                width: 100% !important;
                margin-left: 0 !important;
                margin-top: 4px;
            }
            #tablePortal_wrapper .dataTables_paginate {
                float: none !important;
                text-align: center !important;
                margin-top: 12px !important;
            }
            #tablePortal_wrapper .dataTables_paginate ul.pagination {
                justify-content: center !important;
                flex-wrap: wrap !important;
            }
            #tablePortal_wrapper .dataTables_info {
                text-align: center !important;
                font-size: 11.5px !important;
                margin-bottom: 4px;
            }
        }

        /* Hero banner */
        .hero-banner {
            background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);
            border-radius: 14px;
            padding: 24px 28px;
            color: #ffffff;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.2);
            position: relative;
            overflow: hidden;
        }
        .hero-banner::after {
            content: '\f48b';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            position: absolute;
            right: 20px;
            bottom: -20px;
            font-size: 120px;
            opacity: 0.1;
            color: #ffffff;
        }

        /* Detail Modal Customer Styling */
        .table-detail-portal td {
            padding: 9px 14px;
            vertical-align: middle;
            font-size: 13px;
            border-top: 1px solid #f1f5f9;
        }
        .table-detail-portal tr:first-child td {
            border-top: none;
        }
        .table-detail-portal td.field-label {
            width: 38%;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .table-detail-portal td.field-value {
            color: #0f172a;
            font-weight: 600;
        }
        .portal-detail-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #ffffff;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }
        .portal-detail-card-header {
            background-color: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 16px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #334155;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .portal-doc-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.2s ease;
        }
        .portal-doc-box:hover {
            border-color: #cbd5e1;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
    </style>
</head>
<body>

    <!-- PORTAL NAVBAR -->
    <nav class="navbar portal-navbar sticky-top">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <a href="/gg_app/pages/sumber_agung/portal.php" class="portal-brand">
                <img src="/gg_app/dist/img/sumlogo.png" alt="Logo SUM">
                <div class="portal-brand-text">
                    <h1>SUMBER AGUNG</h1>
                    <small>Portal Dokumen Titipan Delivery Order</small>
                </div>
            </a>

            <div class="d-flex align-items-center">
                <div class="mr-3 text-right d-none d-sm-block">
                    <div class="text-white font-weight-bold" style="font-size: 13px;">
                        <i class="fas fa-user-circle text-primary mr-1"></i> <?= $namaLengkap ?>
                    </div>
                    <small class="text-muted" style="font-size: 11px;">Customer Portal</small>
                </div>
                <a href="/gg_app/logout.php" class="btn btn-outline-danger btn-sm font-weight-bold px-3" title="Keluar dari portal">
                    <i class="fas fa-sign-out-alt mr-1"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <!-- MAIN WRAPPER -->
    <div class="container-fluid px-md-4 py-4">

        <!-- HERO BANNER -->
        <div class="hero-banner">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="font-weight-bold mb-1" style="font-size: 1.6rem;">Selamat Datang, <?= $namaLengkap ?>!</h2>
                    <p class="mb-0 text-white-50" style="font-size: 13.5px;">
                        Halaman ini memuat daftar pengiriman titipan Delivery Order (DO) beserta dokumen Packing List dan Surat Jalan resmi.
                    </p>
                </div>
                <div class="col-md-4 text-md-right mt-3 mt-md-0">
                    <button type="button" class="btn btn-light font-weight-bold text-primary shadow-sm" id="btnRefreshPortal">
                        <i class="fas fa-sync-alt mr-1"></i> Perbarui Data
                    </button>
                </div>
            </div>
        </div>

        <!-- FILTER CARD -->
        <div class="portal-card">
            <div class="card-body py-3 px-4">
                <form id="portalFilterForm" class="row align-items-end">
                    <div class="col-md-4 col-sm-6 mb-2">
                        <label class="small text-muted font-weight-bold mb-1">Dari Tgl DO</label>
                        <input type="date" class="form-control form-control-sm" id="portalDateFrom" value="<?= date('Y-m-01') ?>">
                    </div>
                    <div class="col-md-4 col-sm-6 mb-2">
                        <label class="small text-muted font-weight-bold mb-1">Sampai Tgl DO</label>
                        <input type="date" class="form-control form-control-sm" id="portalDateTo" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4 col-sm-12 mb-2 text-right">
                        <button type="submit" class="btn btn-primary btn-sm font-weight-bold px-3">
                            <i class="fas fa-filter mr-1"></i> Terapkan Filter
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm ml-1" id="btnResetPortalFilter">
                            Reset
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- DATA TABLE CARD -->
        <div class="portal-card">
            <div class="portal-card-header">
                <div>
                    <h5 class="font-weight-bold mb-0 text-dark" style="font-size: 1.15rem;">
                        <i class="fas fa-file-contract text-primary mr-2"></i>Daftar Titipan Delivery Order
                    </h5>
                    <small class="text-muted">Klik pada tombol dokumen untuk melihat atau mengunduh berkas PDF.</small>
                </div>
            </div>
            <div class="card-body p-3">
                <!-- Mobile Swipe Hint Banner -->
                <div class="d-md-none p-2 mb-2 rounded bg-light border text-muted small d-flex align-items-center justify-content-between" style="font-size: 11.5px;">
                    <div>
                        <i class="fas fa-arrows-alt-h text-primary mr-1"></i>
                        <span>Geser tabel ke samping untuk melihat seluruh data</span>
                    </div>
                    <span class="badge badge-primary px-2 py-1"><i class="fas fa-hand-point-right mr-1"></i> Geser</span>
                </div>

                <table id="tablePortal" class="table table-hover table-striped table-bordered table-portal w-100">
                    <thead>
                        <tr>
                            <th style="width: 35px;" class="text-center">#</th>
                            <th>No DO</th>
                            <th>Tgl DO</th>
                            <th>No SO</th>
                            <th>Tgl SC</th>
                            <th>Nama Produk</th>
                            <th>Cust Color</th>
                            <th>Label Jual</th>
                            <th>No Packing</th>
                            <th>No Bale</th>
                            <th class="text-right">Qty DO</th>
                            <th>UOM</th>
                            <th>Keterangan</th>
                            <th class="text-center">Packing List</th>
                            <th class="text-center">Surat Jalan</th>
                            <th style="width: 80px;" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Loaded via AJAX -->
                    </tbody>
                </table>
            </div>
        </div>

        <!-- FOOTER -->
        <footer class="text-center text-muted py-3 small">
            &copy; <?= date('Y') ?> <b>PT SUM</b> — Portal Layanan Sumber Agung. All rights reserved.
        </footer>

    </div>

    <!-- =====================================================================
         MODAL DETAIL CUSTOMER
         ===================================================================== -->
    <div class="modal fade" id="modalPortalDetail" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
                <div class="modal-header bg-dark text-white py-3 px-4">
                    <h5 class="modal-title font-weight-bold" style="font-size: 1.1rem;">
                        <i class="fas fa-file-invoice text-info mr-2"></i>Detail Informasi Titipan DO
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-4" style="background-color: #f8fafc;">
                    
                    <!-- Top Highlight Card -->
                    <div class="p-3 mb-3 bg-white border rounded shadow-sm d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px; border-radius: 10px !important;">
                        <div class="d-flex align-items-center" style="gap: 12px;">
                            <div style="width: 44px; height: 44px; border-radius: 10px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                                <i class="fas fa-truck-loading"></i>
                            </div>
                            <div>
                                <small class="text-muted font-weight-bold d-block text-uppercase" style="font-size: 11px;">Nomor DO / Bale</small>
                                <span class="font-weight-bold text-dark" style="font-family: monospace; font-size: 1.1rem;" id="pDetNoTitipan">-</span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center" style="gap: 20px;">
                            <div>
                                <small class="text-muted font-weight-bold d-block text-uppercase" style="font-size: 11px;">Tanggal DO</small>
                                <span class="font-weight-bold text-dark" id="pDetTglDOHeader">-</span>
                            </div>
                            <div class="text-right">
                                <small class="text-muted font-weight-bold d-block text-uppercase" style="font-size: 11px;">Total Qty DO</small>
                                <span class="font-weight-bold text-success" style="font-size: 1.15rem;" id="pDetQty">-</span>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Panel Kiri: Informasi Dokumen & Referensi -->
                        <div class="col-md-6 mb-3">
                            <div class="portal-detail-card h-100">
                                <div class="portal-detail-card-header">
                                    <i class="fas fa-file-contract text-primary"></i> Data Dokumen & Referensi
                                </div>
                                <div class="p-0">
                                    <table class="table table-sm table-striped mb-0 table-detail-portal">
                                        <tbody>
                                            <tr>
                                                <td class="field-label">No DO</td>
                                                <td class="field-value text-dark font-weight-bold" id="pDetNoDO">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Tgl DO</td>
                                                <td class="field-value text-dark" id="pDetTglDO">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">No Packing</td>
                                                <td class="field-value text-dark font-weight-bold" id="pDetNoPacking">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">No Bale</td>
                                                <td class="field-value text-primary font-weight-bold" id="pDetNoBale">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">No SO</td>
                                                <td class="field-value text-dark font-weight-bold" id="pDetNoSC">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Tgl SC</td>
                                                <td class="field-value text-dark" id="pDetTglSC">-</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Panel Kanan: Rincian Barang & Spesifikasi -->
                        <div class="col-md-6 mb-3">
                            <div class="portal-detail-card h-100">
                                <div class="portal-detail-card-header">
                                    <i class="fas fa-boxes text-info"></i> Data Produk & Spesifikasi
                                </div>
                                <div class="p-0">
                                    <table class="table table-sm table-striped mb-0 table-detail-portal">
                                        <tbody>
                                            <tr>
                                                <td class="field-label">Produk</td>
                                                <td class="field-value text-dark" id="pDetProduct">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Label Jual</td>
                                                <td class="field-value">
                                                    <span class="badge badge-light border px-2 py-1 font-weight-bold" id="pDetLabelJual">-</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Cust Color</td>
                                                <td class="field-value">
                                                    <span class="badge badge-light text-primary border px-2 py-1 font-weight-bold" id="pDetCustColor">-</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Rincian Qty</td>
                                                <td class="field-value font-weight-bold text-dark" id="pDetRincianQty">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Jumlah Batch</td>
                                                <td class="field-value text-dark" id="pDetBatch">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Ket. DO Detail</td>
                                                <td class="field-value text-dark small" id="pDetDodtDesc">-</td>
                                            </tr>
                                            <tr>
                                                <td class="field-label">Total Qty DO</td>
                                                <td class="field-value text-dark" id="pDetQtyDO">-</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Keterangan -->
                    <div class="portal-detail-card mb-3">
                        <div class="portal-detail-card-header">
                            <i class="fas fa-sticky-note text-warning"></i> Keterangan / Catatan
                        </div>
                        <div class="p-3 text-dark bg-white" style="font-size: 13px; line-height: 1.6;" id="pDetKeterangan">-</div>
                    </div>

                    <!-- Berkas Dokumen Terkait -->
                    <div class="portal-detail-card">
                        <div class="portal-detail-card-header">
                            <i class="fas fa-paperclip text-primary"></i> Berkas Dokumen Terkait
                        </div>
                        <div class="p-3 bg-light">
                            <div class="row">
                                <div class="col-md-6 mb-2 mb-md-0" id="boxPL">
                                    <div class="portal-doc-box">
                                        <div class="d-flex align-items-center" style="gap: 12px;">
                                            <div style="width: 38px; height: 38px; border-radius: 8px; background: #eff6ff; color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 18px;">
                                                <i class="fas fa-file-pdf"></i>
                                            </div>
                                            <div>
                                                <div class="font-weight-bold text-dark" style="font-size: 13.5px;">Packing List</div>
                                                <small class="text-muted d-block" style="font-size: 11px;">Dokumen PDF Packing List</small>
                                            </div>
                                        </div>
                                        <div id="actionPL">
                                            <span class="badge badge-secondary">Tidak Ada</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6" id="boxSJ">
                                    <div class="portal-doc-box">
                                        <div class="d-flex align-items-center" style="gap: 12px;">
                                            <div style="width: 38px; height: 38px; border-radius: 8px; background: #ecfdf5; color: #059669; display: flex; align-items: center; justify-content: center; font-size: 18px;">
                                                <i class="fas fa-shipping-fast"></i>
                                            </div>
                                            <div>
                                                <div class="font-weight-bold text-dark" style="font-size: 13.5px;">Surat Jalan</div>
                                                <small class="text-muted d-block" style="font-size: 11px;">Dokumen PDF Surat Jalan</small>
                                            </div>
                                        </div>
                                        <div id="actionSJ">
                                            <span class="badge badge-secondary">Tidak Ada</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer py-2 px-4 bg-light d-flex justify-content-end">
                    <button type="button" class="btn btn-secondary btn-sm px-4 font-weight-bold" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i> Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         MODAL PREVIEW PDF PORTAL
         ===================================================================== -->
    <div class="modal fade" id="modalPortalPDF" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl" style="max-width: 90%; height: 90vh;" role="document">
            <div class="modal-content h-100 border-0 shadow-lg">
                <div class="modal-header bg-dark text-white py-2 px-3">
                    <h6 class="modal-title font-weight-bold" id="portalPdfTitle">
                        <i class="fas fa-file-pdf text-danger mr-2"></i>Dokumen PDF
                    </h6>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-0 h-100">
                    <iframe id="portalPdfFrame" src="" style="width: 100%; height: calc(90vh - 110px); border: none;"></iframe>
                </div>
                <div class="modal-footer py-2 px-3 bg-light">
                    <a href="#" target="_blank" class="btn btn-sm btn-primary" id="btnPortalOpenNewTab">
                        <i class="fas fa-external-link-alt mr-1"></i> Buka di Tab Baru
                    </a>
                    <a href="#" download class="btn btn-sm btn-success" id="btnPortalDownload">
                        <i class="fas fa-download mr-1"></i> Download File
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/jquery/jquery.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables/jquery.dataTables.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/datatables-fixedcolumns/js/dataTables.fixedColumns.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/sweetalert2/sweetalert2.min.js"></script>
    <script src="/gg_app/plugins/AdminLTE-3.2.0/plugins/toastr/toastr.min.js"></script>

    <script>
    $(document).ready(function () {
        const PORTAL_API = '/gg_app/pages/sumber_agung/portal_serverside.php';
        let tablePortal = null;

        const isMobile = window.innerWidth < 768;

        // Init DataTables Portal
        tablePortal = $('#tablePortal').DataTable({
            processing: true,
            serverSide: false,
            scrollX: true,
            scrollCollapse: true,
            autoWidth: false,
            fixedColumns: isMobile ? false : {
                left: 3
            },
            ajax: {
                url: PORTAL_API,
                type: 'GET',
                data: function (d) {
                    d.action    = 'load_portal_data';
                    d.date_from = $('#portalDateFrom').val();
                    d.date_to   = $('#portalDateTo').val();
                },
                dataSrc: function (json) {
                    if (json.status !== 'ok') {
                        toastr.error(json.message || 'Gagal memuat data portal');
                        return [];
                    }
                    return json.data || [];
                }
            },
            columns: [
                { data: 'no', className: 'text-center' },
                { data: 'no_do', render: d => `<strong>${d}</strong>` },
                { data: 'tgl_do' },
                { data: 'no_sc' },
                { data: 'tgl_sc' },
                {
                    data: null,
                    render: function (data, type, row) {
                        return `<div><b>${row.product_name}</b></div><small class="text-muted">${row.product_code || ''}</small>`;
                    }
                },
                {
                    data: 'cust_color',
                    className: 'text-center',
                    render: d => d && d !== '-' ? `<span class="badge badge-light border text-primary font-weight-bold">${d}</span>` : '-'
                },
                {
                    data: 'label_jual',
                    render: d => d && d !== '-' ? `<span class="badge badge-light border text-dark font-weight-bold">${d}</span>` : '-'
                },
                {
                    data: 'no_packing',
                    render: function (d) {
                        if (!d || d === '-') return '-';
                        return d.split(',').map(s => `<span class="badge badge-light border text-dark font-weight-bold mr-1 mb-1">${s.trim()}</span>`).join('');
                    }
                },
                {
                    data: 'no_bale',
                    render: function (d) {
                        if (!d || d === '-') return '-';
                        return d.split(',').map(s => `<span class="badge badge-light border text-primary font-weight-bold mr-1 mb-1">${s.trim()}</span>`).join('');
                    }
                },
                {
                    data: 'do_qty',
                    className: 'text-right',
                    render: d => d !== null ? Number(d).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) : '-'
                },
                { data: 'uom' },
                {
                    data: 'dodtdesc',
                    render: function (data, type, row) {
                        const desc = row.dodtdesc || row.ket_titipan_2 || row.dodesc || '-';
                        if (!desc || desc === '-') return '-';
                        const short = desc.length > 30 ? desc.substring(0, 30) + '...' : desc;
                        return `<span title="${desc}">${short}</span>`;
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    render: function (data, type, row) {
                        if (row.has_packinglist) {
                            const plUrl = row.packinglist_preview_url || row.packinglist_file;
                            const plDownloadUrl = row.packinglist_download_url || row.packinglist_file;
                            const plFilename = row.packinglist_filename || '';
                            return `<button type="button" class="btn-view-doc btn-open-pdf" data-id="${row.id}" data-url="${plUrl}" data-download-url="${plDownloadUrl}" data-filename="${plFilename}" data-title="Packing List - ${row.no_do || row.no_bale || '-'}"><i class="fas fa-file-pdf"></i> Lihat PL</button>`;
                        }
                        return '<span class="text-muted small">-</span>';
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    render: function (data, type, row) {
                        if (row.has_suratjalan) {
                            const sjUrl = row.suratjalan_preview_url || row.suratjalan_file;
                            const sjDownloadUrl = row.suratjalan_download_url || row.suratjalan_file;
                            const sjFilename = row.suratjalan_filename || '';
                            return `<button type="button" class="btn-view-doc-green btn-open-pdf" data-id="${row.id}" data-url="${sjUrl}" data-download-url="${sjDownloadUrl}" data-filename="${sjFilename}" data-title="Surat Jalan - ${row.no_do || row.no_bale || '-'}"><i class="fas fa-file-alt"></i> Lihat SJ</button>`;
                        }
                        return '<span class="text-muted small">-</span>';
                    }
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    render: function (data, type, row) {
                        return `
                            <button type="button" class="btn btn-sm btn-outline-primary btn-portal-detail font-weight-bold" data-id="${row.id}" title="Lihat Detail Lengkap">
                                <i class="fas fa-eye mr-1"></i> Detail
                            </button>
                        `;
                    }
                }
            ],
            order: [[2, 'desc']], // Urut berdasarkan Tanggal DO terbaru
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "Semua"]],
            pagingType: "simple_numbers",
            language: {
                processing: "Memproses...",
                search: "Cari:",
                lengthMenu: "Tampilkan _MENU_ data per halaman",
                info: "Menampilkan _START_ - _END_ dari _TOTAL_ data",
                infoEmpty: "Menampilkan 0 data",
                infoFiltered: "(disaring dari _MAX_ total data)",
                zeroRecords: "Belum ada dokumen titipan yang dipublikasikan",
                emptyTable: "Belum ada dokumen titipan yang tersedia",
                paginate: {
                    first: "Pertama",
                    last: "Terakhir",
                    next: "›",
                    previous: "‹"
                }
            }
        });

        // Refresh & Filter
        $('#btnRefreshPortal').on('click', function () {
            tablePortal.ajax.reload(null, false);
            toastr.info('Data diperbarui');
        });

        $('#portalFilterForm').on('submit', function (e) {
            e.preventDefault();
            tablePortal.ajax.reload();
        });

        $('#btnResetPortalFilter').on('click', function () {
            $('#portalDateFrom').val('<?= date('Y-m-01') ?>');
            $('#portalDateTo').val('<?= date('Y-m-d') ?>');
            tablePortal.ajax.reload();
        });

        // ─── VIEW PDF & AUTO MARK VIEWED ────────────────────────────────────
        $(document).on('click', '.btn-open-pdf', function () {
            const id = $(this).attr('data-id') || $(this).data('id');
            const url = $(this).attr('data-url') || $(this).data('url');
            const downloadUrl = $(this).attr('data-download-url') || url;
            const filename = $(this).attr('data-filename') || '';
            const title = $(this).attr('data-title') || $(this).data('title');

            if (!url) return;

            // Catat viewed ke server
            $.post(PORTAL_API, { action: 'mark_viewed', id: id });

            $('#portalPdfTitle').html(`<i class="fas fa-file-pdf text-danger mr-2"></i> ${title}`);
            $('#portalPdfFrame').attr('src', url);
            $('#btnPortalOpenNewTab').attr('href', url);
            $('#btnPortalDownload').attr('href', downloadUrl).attr('download', filename);
            $('#modalPortalPDF').modal('show');
        });

        // ─── DETAIL MODAL CUSTOMER ──────────────────────────────────────────
        $(document).on('click', '.btn-portal-detail', function () {
            const id = $(this).data('id');

            $.getJSON(PORTAL_API, { action: 'get_portal_detail', id: id }, function (res) {
                if (res.status !== 'ok' || !res.data) {
                    toastr.error(res.message || 'Gagal memuat detail.');
                    return;
                }

                const d = res.data;
                const qtyDOStr = d.do_qty !== null ? `${Number(d.do_qty).toLocaleString('id-ID')} ${d.uom}` : '-';

                $('#pDetTglDOHeader').text(d.tgl_do || '-');
                const noBaleDisplay = d.no_bale && d.no_bale !== '-' ? `${d.no_do} (Bale: ${d.no_bale})` : (d.no_titipan && d.no_titipan !== '-' ? d.no_titipan : d.no_do);
                $('#pDetNoTitipan').text(noBaleDisplay);
                $('#pDetNoDO').text(d.no_do || '-');
                $('#pDetTglDO').text(d.tgl_do || '-');
                $('#pDetNoPacking').text(d.no_packing || '-');
                $('#pDetNoBale').text(d.no_bale || '-');
                $('#pDetNoSC').text(d.no_sc || '-');
                $('#pDetTglSC').text(d.tgl_sc || '-');
                
                if (d.product_code) {
                    $('#pDetProduct').html(`${d.product_name} <br><span class="badge badge-light border text-dark font-monospace mt-1" style="font-size: 11px;">${d.product_code}</span>`);
                } else {
                    $('#pDetProduct').text(d.product_name || '-');
                }

                $('#pDetCustColor').text(d.cust_color || '-');
                $('#pDetLabelJual').text(d.label_jual || '-');

                let rincianQtyText = '';
                if (d.totqtyyard !== null) {
                    rincianQtyText += `${Number(d.totqtyyard).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} Yard`;
                }
                if (d.totqtym !== null) {
                    rincianQtyText += (rincianQtyText ? ' / ' : '') + `${Number(d.totqtym).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} Meter`;
                }
                $('#pDetRincianQty').text(rincianQtyText || qtyDOStr);
                $('#pDetBatch').text(d.countbatch !== null && d.countbatch !== undefined ? `${d.countbatch} Roll / Batch` : '-');
                $('#pDetDodtDesc').text(d.dodtdesc || '-');

                $('#pDetQtyDO').text(qtyDOStr);
                $('#pDetQty').text(qtyDOStr);
                $('#pDetKeterangan').text(d.ket_titipan_2 || d.ket_titipan_1 || d.dodesc || 'Tidak ada catatan tambahan.');

                // Action PL
                if (d.packinglist_file) {
                    const plUrl = d.packinglist_preview_url || d.packinglist_file;
                    const plDownloadUrl = d.packinglist_download_url || d.packinglist_file;
                    const plFilename = d.packinglist_filename || '';
                    $('#actionPL').html(`
                        <button type="button" class="btn btn-sm btn-primary btn-open-pdf" data-id="${d.id}" data-url="${plUrl}" data-download-url="${plDownloadUrl}" data-filename="${plFilename}" data-title="Packing List - ${d.no_do || d.no_titipan}">
                            <i class="fas fa-eye mr-1"></i> Buka File
                        </button>
                    `);
                } else {
                    $('#actionPL').html('<span class="badge badge-secondary">Belum Tersedia</span>');
                }

                // Action SJ
                if (d.suratjalan_file) {
                    const sjUrl = d.suratjalan_preview_url || d.suratjalan_file;
                    const sjDownloadUrl = d.suratjalan_download_url || d.suratjalan_file;
                    const sjFilename = d.suratjalan_filename || '';
                    $('#actionSJ').html(`
                        <button type="button" class="btn btn-sm btn-success btn-open-pdf" data-id="${d.id}" data-url="${sjUrl}" data-download-url="${sjDownloadUrl}" data-filename="${sjFilename}" data-title="Surat Jalan - ${d.no_do || d.no_titipan}">
                            <i class="fas fa-eye mr-1"></i> Buka File
                        </button>
                    `);
                } else {
                    $('#actionSJ').html('<span class="badge badge-secondary">Belum Tersedia</span>');
                }

                $('#modalPortalDetail').modal('show');
            });
        });
    });
    </script>
</body>
</html>
