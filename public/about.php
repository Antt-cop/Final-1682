<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
$page_name = 'about';
$page_title = 'About Us - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>ABOUT US</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                        <li class="breadcrumb-item active">ABOUT US</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start About Page  -->
    <div class="about-box-main">
        <div class="container">
            <div class="row">
				<div class="col-lg-6">
                    <div class="banner-frame"> <img class="img-fluid" src="<?= asset_img('images/about-img.jpg') ?>" alt="About Dong Khoi Store" />
                    </div>
                </div>
                <div class="col-lg-6">
                    <h2 class="noo-sh-title-top">We are <span>Dong Khoi Store</span></h2>
                    <p><strong>Dong Khoi Store</strong> is a specialized B2B FMCG &amp; packaged food distribution hub operating from our central multi-zone warehouse in <strong>Ninh Kieu District, Can Tho City</strong>. We bridge the supply gap for school canteens, university cafeterias, industrial dining halls, and local wholesale distributors across Can Tho.</p>
                    <p>Every SKU in our catalog — spanning Beverages, Canned Goods, Fresh &amp; Frozen Foods, and Dry Pantry Goods — is tracked by batch number, expiration date, and official Food Safety Certification (ATTP). Whether you order flexible small quantities via GHN Express or full-case standing contracts with our 30-day monthly trade credit and free scheduled fleet deliveries, Dong Khoi Store guarantees transparent wholesale pricing and on-time cold-chain fulfillment.</p>
                    <a class="btn hvr-hover" href="<?= BASE_URL ?>/index.php#dailyDiscoverSection">Explore Wholesale Catalog</a>
                </div>
            </div>
            <div class="row my-5">
                <div class="col-sm-6 col-lg-4">
                    <div class="service-block-inner">
                        <h3>3-Zone Cold-Chain WMS</h3>
                        <p>Dedicated Ambient, Chilled (0–4°C), and Frozen (-18°C) storage zones in Can Tho City with strict lot/expiry traceability and ATTP documentation.</p>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="service-block-inner">
                        <h3>Two-Tier B2B &amp; Retail</h3>
                        <p>Tailored workflows for Tier-1 Wholesale Distributors (full-case MOQ, 5–20% volume tiers, Master Contracts, 30-day credit) and Tier-2 Canteens (flexible packs &amp; instant checkout).</p>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="service-block-inner">
                        <h3>Reliable Can Tho Delivery</h3>
                        <p>Zero-fee scheduled B2B fleet batches for contract partners, internal truck dispatch for heavy wholesale orders, and GHN Express for rapid small-parcel restocks.</p>
                    </div>
                </div>
            </div>
            <div class="row my-4">
                <div class="col-12">
                    <h2 class="noo-sh-title">Our Operations Team</h2>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="hover-team">
                        <div class="our-team"> <img src="<?= asset_img('images/about-team-wms.jpg') ?>" alt="Warehouse & WMS" style="height:240px; width:100%; object-fit:cover;" />
                            <div class="team-content">
                                <h3 class="title">Warehouse &amp; WMS</h3> <span class="post">Can Tho Central Hub</span> </div>
                            <div class="icon"> <i class="fa fa-warehouse" aria-hidden="true"></i> </div>
                        </div>
                        <div class="team-description">
                            <p>Oversees 3-zone inventory control, lot/expiry verification, and full-case picking manifests.</p>
                        </div>
                        <hr class="my-0"> </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="hover-team">
                        <div class="our-team"> <img src="<?= asset_img('images/about-team-contracts.jpg') ?>" alt="B2B Contracts & Credit" style="height:240px; width:100%; object-fit:cover;" />
                            <div class="team-content">
                                <h3 class="title">B2B Contracts &amp; Credit</h3> <span class="post">Partner Success</span> </div>
                            <div class="icon"> <i class="fa fa-handshake" aria-hidden="true"></i> </div>
                        </div>
                        <div class="team-description">
                            <p>Manages distributor onboarding, Master Supply Agreements, and monthly 30-day SOA reconciliation.</p>
                        </div>
                        <hr class="my-0"> </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="hover-team">
                        <div class="our-team"> <img src="<?= asset_img('images/about-team-fleet.jpg') ?>" alt="Fleet & GHN Logistics" style="height:240px; width:100%; object-fit:cover;" />
                            <div class="team-content">
                                <h3 class="title">Fleet &amp; GHN Logistics</h3> <span class="post">Delivery Operations</span> </div>
                            <div class="icon"> <i class="fa fa-truck" aria-hidden="true"></i> </div>
                        </div>
                        <div class="team-description">
                            <p>Coordinates weekly Can Tho fleet consolidations, express GHN dispatches, and delivery claim resolutions.</p>
                        </div>
                        <hr class="my-0"> </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End About Page -->

<?php
include INCLUDES_PATH . '/footer.php';
?>



