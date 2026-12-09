<?php

namespace Database\Seeders;

use App\Models\BrandLogo;
use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        $this->createSeedSvgs();

        // Site Settings
        $settings = [
            ['key' => 'site_name', 'value' => 'VardanShop', 'group' => 'general'],
            ['key' => 'site_tagline', 'value' => 'Trusted Online Shopping for Fashion, Electronics & Wholesale', 'group' => 'general'],
            ['key' => 'default_unlock_price', 'value' => '100', 'group' => 'payment'],
            ['key' => 'payment_mode', 'value' => 'razorpay', 'group' => 'payment'],
            ['key' => 'razorpay_key', 'value' => '', 'group' => 'payment'],
            ['key' => 'razorpay_secret', 'value' => '', 'group' => 'payment'],
            ['key' => 'auto_approve_listings', 'value' => '0', 'group' => 'moderation'],
            ['key' => 'default_meta_title', 'value' => 'VardanShop - Online Shopping for Fashion, Electronics & More', 'group' => 'seo'],
            ['key' => 'default_meta_description', 'value' => 'Shop verified brands and authorized sellers on VardanShop with fast delivery and secure Razorpay payments.', 'group' => 'seo'],
            ['key' => 'default_meta_keywords', 'value' => 'VardanShop, fashion, ethnic wear, western dress, electronics, online shopping', 'group' => 'seo'],
            ['key' => 'contact_email', 'value' => 'shivamtiwari6393662380@gmail.com', 'group' => 'general'],
            ['key' => 'contact_phone', 'value' => '+91-98765-43210', 'group' => 'general'],
        ];

        foreach ($settings as $setting) {
            SiteSetting::updateOrCreate(['key' => $setting['key']], $setting);
        }

        // Users
        $admin = User::updateOrCreate(
            ['email' => 'admin@infobazaar.test'],
            [
                'name' => 'Platform Admin',
                'password' => Hash::make('Admin@12345'),
                'role' => 'admin',
                'phone' => '+91-9811100001',
                'company_name' => 'InfoBazaar HQ',
                'city' => 'New Delhi',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $seller1 = User::updateOrCreate(
            ['email' => 'seller@infobazaar.test'],
            [
                'name' => 'Rajesh Agarwal (Wholesaler)',
                'password' => Hash::make('Seller@12345'),
                'role' => 'seller',
                'phone' => '+91-9822200002',
                'company_name' => 'Agarwal Trade & Properties',
                'city' => 'Surat',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $seller2 = User::updateOrCreate(
            ['email' => 'wholesale@infobazaar.test'],
            [
                'name' => 'Meera Textiles & Estates',
                'password' => Hash::make('Seller@12345'),
                'role' => 'seller',
                'phone' => '+91-9833300003',
                'company_name' => 'Meera Wholesale Hub',
                'city' => 'Jaipur',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'consumer@infobazaar.test'],
            [
                'name' => 'Amit Sharma (Buyer)',
                'password' => Hash::make('Consumer@12345'),
                'role' => 'consumer',
                'phone' => '+91-9844400004',
                'company_name' => 'Sharma Retail Store',
                'city' => 'Noida',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // Categories & Subcategories (8 categories, 36 subcategories)
        $catalog = [
            [
                'name' => 'Real Estate',
                'icon' => 'building',
                'badge_color' => 'indigo',
                'description' => 'Verified residential flats, commercial shops, industrial plots, warehouses, and rental properties directly from owners & builders.',
                'meta_keywords' => 'real estate, flats for sale, commercial shop, warehouse, plots',
                'subs' => [
                    'Residential Flats & Apartments',
                    'Commercial Shops & Showrooms',
                    'Plots & Industrial Land',
                    'Warehouses & Godowns',
                    'Office Spaces & Co-working',
                ],
            ],
            [
                'name' => 'Garments & Apparel',
                'icon' => 'shirt',
                'badge_color' => 'rose',
                'description' => 'Direct factory-lot garments, ethnic wear, men’s shirts, denim, kids wear, and seasonal apparel from verified manufacturers.',
                'meta_keywords' => 'garments wholesale, kurti wholesale, mens shirts factory, surat textiles',
                'subs' => [
                    'Men\'s Shirts & Formal Wear',
                    'Women\'s Ethnic & Kurtis',
                    'Denim Jeans & Casuals',
                    'Kids Wear Wholesale',
                    'Winter Jackets & Hoodies',
                ],
            ],
            [
                'name' => 'Electronics & Appliances',
                'icon' => 'cpu',
                'badge_color' => 'sky',
                'description' => 'Bulk consumer electronics, LED TVs, smart gadgets, kitchen appliances, and refurbished IT hardware with live stock status.',
                'meta_keywords' => 'electronics wholesale, led tv bulk, home appliances dealer',
                'subs' => [
                    'Smartphones & Mobile Accessories',
                    'LED TVs & Home Appliances',
                    'Laptops & Computer Hardware',
                    'CCTV & Security Systems',
                ],
            ],
            [
                'name' => 'Wholesale & FMCG',
                'icon' => 'package',
                'badge_color' => 'emerald',
                'description' => 'Fast-moving consumer goods, food grains, spices, packaged snacks, and personal care items straight from distributors.',
                'meta_keywords' => 'fmcg wholesale, basmati rice bulk, grocery distributor',
                'subs' => [
                    'Grains, Rice & Pulses',
                    'Packaged Foods & Beverages',
                    'Cosmetics & Personal Care',
                    'Cleaning & Household Supplies',
                ],
            ],
            [
                'name' => 'Industrial Machinery',
                'icon' => 'cog',
                'badge_color' => 'amber',
                'description' => 'Ready-to-dispatch packaging machines, textile looms, CNC tools, and food processing equipment.',
                'meta_keywords' => 'industrial machinery, packaging machine, cnc machine, textile loom',
                'subs' => [
                    'Packaging & Sealing Machines',
                    'Textile & Stitching Machinery',
                    'CNC & Workshop Tools',
                    'Food Processing Equipment',
                ],
            ],
            [
                'name' => 'Furniture & Decor',
                'icon' => 'sofa',
                'badge_color' => 'orange',
                'description' => 'Solid wood furniture, modular office workstations, hotel furniture, and interior lighting in wholesale quantities.',
                'meta_keywords' => 'wholesale furniture, office chairs bulk, wooden furniture jodhpur',
                'subs' => [
                    'Office Chairs & Workstations',
                    'Solid Wood Home Furniture',
                    'Modular Kitchens & Wardrobes',
                    'LED Lighting & Chandeliers',
                ],
            ],
            [
                'name' => 'Automobiles & Spare Parts',
                'icon' => 'truck',
                'badge_color' => 'slate',
                'description' => 'Commercial cargo vehicles, EV scooters, OEM spare parts, batteries, and tyres available for immediate dispatch.',
                'meta_keywords' => 'commercial vehicles, auto spare parts wholesale, ev scooters',
                'subs' => [
                    'Commercial Trucks & Tempos',
                    'Electric Two-Wheelers',
                    'Two & Four Wheeler Spare Parts',
                    'Tyres, Batteries & Lubricants',
                ],
            ],
            [
                'name' => 'Raw Materials & Packaging',
                'icon' => 'layers',
                'badge_color' => 'teal',
                'description' => 'Corrugated boxes, cotton yarn, polymer granules, steel sheets, and construction materials direct from mills.',
                'meta_keywords' => 'raw materials, corrugated boxes wholesale, cotton yarn, packaging',
                'subs' => [
                    'Corrugated Boxes & Mailers',
                    'Cotton & Polyester Yarn',
                    'Construction Steel & Cement',
                    'Plastic Granules & Resins',
                ],
            ],
        ];

        $categoryMap = [];
        $subcategoryMap = [];

        foreach ($catalog as $cIdx => $catData) {
            $category = Category::updateOrCreate(
                ['slug' => Str::slug($catData['name'])],
                [
                    'name' => $catData['name'],
                    'icon' => $catData['icon'],
                    'badge_color' => $catData['badge_color'],
                    'description' => $catData['description'],
                    'meta_title' => "{$catData['name']} - Verified Suppliers & Stock | InfoBazaar",
                    'meta_description' => $catData['description'],
                    'meta_keywords' => $catData['meta_keywords'],
                    'sort_order' => $cIdx + 1,
                    'is_active' => true,
                ]
            );
            $categoryMap[$catData['name']] = $category;

            $staticSubImages = [
                'garments-apparel-mens-shirts-formal-wear' => 'images/Premium Cotton Plaid Shirt Stack (1).png',
                'garments-apparel-denim-jeans-casuals' => 'images/Three-Panel Denim Jeans Showcase (1).png',
                'garments-apparel-kids-wear-wholesale' => 'images/Kids Wear_ Little Style, Big Smiles (1).png',
                'electronics-appliances-smartphones-mobile-accessories' => 'images/Smartphones and Accessories Showcase (1).png',
                'furniture-decor-led-lighting-chandeliers' => 'images/Brighten Your World_ LED Lighting & Chandeliers.png',
                'furniture-decor-modular-kitchens-wardrobes' => 'images/Smart Spaces, Better Living.png',
            ];

            foreach ($catData['subs'] as $sIdx => $subName) {
                $subSlug = Str::slug($catData['name'] . '-' . $subName);
                $subImg = isset($staticSubImages[$subSlug]) && File::exists(public_path($staticSubImages[$subSlug]))
                    ? $staticSubImages[$subSlug]
                    : $this->createSubcategorySvg($subSlug, $subName, $catData['badge_color']);

                $sub = Subcategory::firstOrCreate(
                    ['slug' => $subSlug],
                    [
                        'category_id' => $category->id,
                        'name' => $subName,
                        'image' => $subImg,
                        'description' => "Explore verified {$subName} products in {$catData['name']} on VardanShop.",
                        'meta_title' => "{$subName} - {$catData['name']} | VardanShop",
                        'meta_description' => "Shop {$subName} with verified brand quality and fast delivery.",
                        'meta_keywords' => "{$subName}, {$catData['name']}, VardanShop",
                        'sort_order' => $sIdx + 1,
                        'is_active' => true,
                    ]
                );
                $subcategoryMap[$subName] = $sub;
            }
        }

        // Seed Products across categories
        $products = [
            [
                'user_id' => $seller1->id,
                'cat' => 'Real Estate',
                'sub' => 'Commercial Shops & Showrooms',
                'title' => 'Main Road Corner Commercial Shop (650 Sq.Ft) - Ready Possession',
                'listing_type' => 'property',
                'image' => 'images/products/main-road-corner-commercial-shop-650-sqft-ready-possession.jpg',
                'public_summary' => 'Prime ground-floor corner commercial showroom in high-footfall market area. Clear freehold registry, 18 ft front glass elevation, and dedicated parking.',
                'price' => 4850000,
                'price_unit' => 'Total Price',
                'info_unlock_price' => 100,
                'availability_status' => 'available',
                'stock_quantity' => 2,
                'min_order_quantity' => '1 Unit',
                'city' => 'Noida',
                'state' => 'Uttar Pradesh',
                'is_featured' => true,
                'seller_contact_name' => 'Vikram Malhotra (Direct Owner)',
                'seller_phone' => '+91-98104-55210',
                'seller_whatsapp' => '+919810455210',
                'seller_email' => 'vikram.estates@example.com',
                'exact_address' => 'Plot C-14, Ground Floor, Sector 18 Market Complex, Noida - 201301',
                'private_details' => "Registry Status: Freehold Clear Title (2024 Mutation Done)\nExpected Rental Yield: ₹45,000/month\nNegotiation Margin: Up to 5% on 30-day full payment\nSite Visit Timings: 10 AM - 7 PM daily\nFloor Plan & NOC PDF available via WhatsApp upon contact.",
            ],
            [
                'user_id' => $seller2->id,
                'cat' => 'Real Estate',
                'sub' => 'Residential Flats & Apartments',
                'title' => '3 BHK Luxury Builder Floor (1650 Sq.Ft) with Lift & Stilt Parking',
                'listing_type' => 'property',
                'image' => 'images/products/3-bhk-luxury-builder-floor-1650-sqft-with-lift-stilt-parking.jpg',
                'public_summary' => 'Brand new semi-furnished 3 BHK apartment in gated society near metro corridor. Modular kitchen, 3 balconies, power backup, and bank loan approved.',
                'price' => 7200000,
                'price_unit' => 'Total Price',
                'info_unlock_price' => 100,
                'availability_status' => 'limited_stock',
                'stock_quantity' => 3,
                'min_order_quantity' => '1 Flat',
                'city' => 'Gurugram',
                'state' => 'Haryana',
                'is_featured' => true,
                'seller_contact_name' => 'Sandeep Yadav',
                'seller_phone' => '+91-98991-77432',
                'seller_whatsapp' => '+919899177432',
                'seller_email' => 'sandeep.floors@example.com',
                'exact_address' => 'Block D-48, Sushant Lok Phase 2, Sector 56, Gurugram - 122011',
                'private_details' => "Available Floors: 1st and 3rd Floor with Roof Rights (3rd)\nLoan Approved: SBI, HDFC, ICICI\nDirect Builder Deal: Zero Brokerage\nRegistry & Possession: Immediate.",
            ],
            [
                'user_id' => $seller1->id,
                'cat' => 'Real Estate',
                'sub' => 'Warehouses & Godowns',
                'title' => '12,000 Sq.Ft RCC Industrial Warehouse / Godown on NH-48',
                'listing_type' => 'property',
                'image' => 'images/products/12000-sqft-rcc-industrial-warehouse-godown-on-nh-48.jpg',
                'public_summary' => 'Heavy-duty Trimix flooring godown with 28 ft center height, 3 loading docks, 3-phase industrial electricity, and 40-ft container access.',
                'price' => 240000,
                'price_unit' => 'per month (Lease)',
                'info_unlock_price' => 150,
                'availability_status' => 'available',
                'stock_quantity' => 1,
                'min_order_quantity' => '12,000 Sq.Ft',
                'city' => 'Bhiwandi',
                'state' => 'Maharashtra',
                'is_featured' => false,
                'seller_contact_name' => 'Harish Patel',
                'seller_phone' => '+91-98201-66421',
                'seller_whatsapp' => '+919820166421',
                'seller_email' => 'harish.logistics@example.com',
                'exact_address' => 'Gala No. 7-9, Shree Ganesh Logistics Park, Padgha Road, Bhiwandi - 421302',
                'private_details' => "Fire NOC & Industrial License active\nSecurity Deposit: 4 Months\nLock-in Period: 11 Months\nImmediate handover with CCTV & Guard Cabin.",
            ],
            [
                'user_id' => $seller1->id,
                'cat' => 'Garments & Apparel',
                'sub' => 'Men\'s Shirts & Formal Wear',
                'title' => '100% Pure Cotton Men’s Casual & Formal Shirts - Wholesale Factory Lot',
                'listing_type' => 'wholesale',
                'image' => 'images/products/100-pure-cotton-mens-casual-formal-shirts-wholesale-factory-lot.jpg',
                'public_summary' => 'Direct mill-grade 40s & 60s cotton twill and oxford shirts in M, L, XL, XXL size ratio. Branded stitching finish with custom tag option for wholesalers.',
                'price' => 265,
                'price_unit' => 'per piece (Wholesale)',
                'info_unlock_price' => 100,
                'availability_status' => 'wholesale_ready',
                'stock_quantity' => 4500,
                'min_order_quantity' => '50 Pieces',
                'city' => 'Ahmedabad',
                'state' => 'Gujarat',
                'is_featured' => true,
                'seller_contact_name' => 'Rajesh Agarwal',
                'seller_phone' => '+91-98250-33819',
                'seller_whatsapp' => '+919825033819',
                'seller_email' => 'orders@agarwalapparels.example.com',
                'exact_address' => 'Unit 204, Sumel Business Park 4, Kalupur Railway Station Road, Ahmedabad - 380002',
                'private_details' => "Color Chart: 18 solid & 12 check designs ready in stock\nTiered Rate: ₹265 (50+ pcs), ₹245 (250+ pcs), ₹228 (1000+ pcs)\nGST Billing: 5% extra\nSame-day Transport Dispatch via VRL / TCI / Maruti.",
            ],
            [
                'user_id' => $seller2->id,
                'cat' => 'Garments & Apparel',
                'sub' => 'Women\'s Ethnic & Kurtis',
                'title' => 'Jaipuri Rayon & Cotton Embroidery Kurti Set (3-Piece) Bulk Stock',
                'listing_type' => 'wholesale',
                'image' => 'images/products/jaipuri-rayon-cotton-embroidery-kurti-set-3-piece-bulk-stock.jpg',
                'public_summary' => 'Festival & boutique collection 3-piece kurti pant dupatta sets in S to 3XL. Color-fast handblock and sequence embroidery ready for immediate dispatch.',
                'price' => 420,
                'price_unit' => 'per set',
                'info_unlock_price' => 100,
                'availability_status' => 'wholesale_ready',
                'stock_quantity' => 2200,
                'min_order_quantity' => '24 Sets (6 Catalogs)',
                'city' => 'Jaipur',
                'state' => 'Rajasthan',
                'is_featured' => true,
                'seller_contact_name' => 'Meera Rathore',
                'seller_phone' => '+91-98290-44112',
                'seller_whatsapp' => '+919829044112',
                'seller_email' => 'meera.kurtihub@example.com',
                'exact_address' => 'Plot 19, Sanganer Textile Zone, Sitapura Industrial Area, Jaipur - 302022',
                'private_details' => "Fabric: 14KG Heavy Rayon & 60x60 Pure Cambric Cotton\nExport Quality Interlock Stitching\nVideo Call Stock Inspection Available\nCOD Token 20% + Balance on LR Copy.",
            ],
            [
                'user_id' => $seller1->id,
                'cat' => 'Garments & Apparel',
                'sub' => 'Denim Jeans & Casuals',
                'title' => 'Stretchable Lycra Men’s Denim Jeans - Tank Road Factory Direct',
                'listing_type' => 'wholesale',
                'image' => 'images/products/stretchable-lycra-mens-denim-jeans-tank-road-factory-direct.jpg',
                'public_summary' => '11.5 oz knitted & dobby stretchable denim jeans in 28-36 waist sizes. Enzyme wash, heavy YKK zip, and zero shrinkage guarantee.',
                'price' => 385,
                'price_unit' => 'per piece',
                'info_unlock_price' => 100,
                'availability_status' => 'available',
                'stock_quantity' => 3000,
                'min_order_quantity' => '40 Pieces',
                'city' => 'New Delhi',
                'state' => 'Delhi',
                'is_featured' => false,
                'seller_contact_name' => 'Imran Khan',
                'seller_phone' => '+91-98114-90231',
                'seller_whatsapp' => '+919811490231',
                'seller_email' => 'tankroaddenim@example.com',
                'exact_address' => 'Gali No. 3, Building 412, Tank Road, Karol Bagh, New Delhi - 110005',
                'private_details' => "Wash Options: Ice Blue, Charcoal Grey, Indigo, Black\nPrivate Label Branding available for 300+ pieces\nSample Pack of 5 pieces available at ₹2,200.",
            ],
            [
                'user_id' => $seller2->id,
                'cat' => 'Electronics & Appliances',
                'sub' => 'LED TVs & Home Appliances',
                'title' => '43-Inch Frameless 4K Smart Android LED TV - Dealer & Bulk Lot',
                'listing_type' => 'wholesale',
                'image' => 'images/products/43-inch-frameless-4k-smart-android-led-tv-dealer-bulk-lot.jpg',
                'public_summary' => 'A+ Grade IPS panel 4K UHD Smart LED TVs with dual-band Wi-Fi, 20W Dolby soundbar speakers, and 1-year replacement warranty.',
                'price' => 11800,
                'price_unit' => 'per unit (MOQ 5)',
                'info_unlock_price' => 100,
                'availability_status' => 'wholesale_ready',
                'stock_quantity' => 340,
                'min_order_quantity' => '5 Units',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
                'is_featured' => true,
                'seller_contact_name' => 'Rohan Deshmukh',
                'seller_phone' => '+91-98212-88760',
                'seller_whatsapp' => '+919821288760',
                'seller_email' => 'rohan.electronics@example.com',
                'exact_address' => 'Gala 12, Lamington Trade Center, Grant Road East, Mumbai - 400007',
                'private_details' => "Also available: 32\" HD (₹6,400) & 55\" QLED (₹21,500)\nOEM / White-label box printing possible\nPan-India insured courier with wooden crate.",
            ],
            [
                'user_id' => $seller1->id,
                'cat' => 'Wholesale & FMCG',
                'sub' => 'Grains, Rice & Pulses',
                'title' => '1121 Steam Basmati Rice (Extra Long Grain) - 25 Kg Export Bags',
                'listing_type' => 'wholesale',
                'image' => 'images/products/1121-steam-basmati-rice-extra-long-grain-25-kg-export-bags.jpg',
                'public_summary' => 'Aged 18-month premium 1121 Steam Basmati Rice directly from Karnal rice mill. Sortex cleaned, zero broken guarantee, ready for domestic & export buyers.',
                'price' => 76,
                'price_unit' => 'per kg',
                'info_unlock_price' => 100,
                'availability_status' => 'wholesale_ready',
                'stock_quantity' => 12000,
                'min_order_quantity' => '1000 Kg (40 Bags)',
                'city' => 'Karnal',
                'state' => 'Haryana',
                'is_featured' => false,
                'seller_contact_name' => 'Gurpreet Singh',
                'seller_phone' => '+91-98120-55901',
                'seller_whatsapp' => '+919812055901',
                'seller_email' => 'karnal.mills@example.com',
                'exact_address' => 'Taraori Rice Mill Complex, GT Road NH-44, Karnal - 132116',
                'private_details' => "Mill Rate Ex-Karnal: ₹74.50/kg for full truckload (10 Ton+)\nFSSAI & APEDA Certified\nCustom 5kg/10kg/25kg PP or Jute bag packing available.",
            ],
            [
                'user_id' => $seller2->id,
                'cat' => 'Industrial Machinery',
                'sub' => 'Packaging & Sealing Machines',
                'title' => 'Automatic Pouch Packing & Nitrogen Flushing Machine (SS-304)',
                'listing_type' => 'wholesale',
                'image' => 'images/products/automatic-pouch-packing-nitrogen-flushing-machine-ss-304.jpg',
                'public_summary' => 'High-speed 40-60 pouches/min automatic FFS packaging machine for namkeen, spices, and dry fruits. Single-phase power compatible.',
                'price' => 145000,
                'price_unit' => 'per machine',
                'info_unlock_price' => 100,
                'availability_status' => 'available',
                'stock_quantity' => 8,
                'min_order_quantity' => '1 Machine',
                'city' => 'Faridabad',
                'state' => 'Haryana',
                'is_featured' => true,
                'seller_contact_name' => 'Anil Verma',
                'seller_phone' => '+91-98108-71234',
                'seller_whatsapp' => '+919810871234',
                'seller_email' => 'verma.machinery@example.com',
                'exact_address' => 'Plot 88, Sector 24 Industrial Estate, Faridabad - 121005',
                'private_details' => "Warranty: 18 Months on PLC & Heater Assembly\nFree Onsite Installation & Operator Training\nLive Factory Trial Video available.",
            ],
            [
                'user_id' => $seller1->id,
                'cat' => 'Furniture & Decor',
                'sub' => 'Office Chairs & Workstations',
                'title' => 'Ergonomic Mesh High-Back Office Chairs - Corporate Bulk Stock',
                'listing_type' => 'wholesale',
                'image' => 'images/products/ergonomic-mesh-high-back-office-chairs-corporate-bulk-stock.jpg',
                'public_summary' => 'Breathable Korean mesh high-back chairs with lumbar support, Class-4 hydraulic gas lift, and heavy chrome base. Ready for office & dealer orders.',
                'price' => 2850,
                'price_unit' => 'per chair',
                'info_unlock_price' => 100,
                'availability_status' => 'wholesale_ready',
                'stock_quantity' => 600,
                'min_order_quantity' => '10 Chairs',
                'city' => 'Bengaluru',
                'state' => 'Karnataka',
                'is_featured' => false,
                'seller_contact_name' => 'Karthik Rao',
                'seller_phone' => '+91-98450-19283',
                'seller_whatsapp' => '+919845019283',
                'seller_email' => 'karthik.seating@example.com',
                'exact_address' => 'No. 42, Peenya 2nd Stage Industrial Area, Bengaluru - 560058',
                'private_details' => "Bulk Rate (50+): ₹2,550/unit\n2-Year Warranty on Hydraulic & Mechanism\nKnock-down carton packing for low freight.",
            ],
            [
                'user_id' => $seller2->id,
                'cat' => 'Automobiles & Spare Parts',
                'sub' => 'Electric Two-Wheelers',
                'title' => 'Commercial Delivery Electric Scooter (110 Km Range, LFP Battery)',
                'listing_type' => 'wholesale',
                'image' => 'images/products/commercial-delivery-electric-scooter-110-km-range-lfp-battery.jpg',
                'public_summary' => 'Heavy-duty cargo electric scooter built for last-mile delivery fleets. Detachable 60V 32Ah LFP battery, 180 kg payload capacity.',
                'price' => 54000,
                'price_unit' => 'per unit (Fleet Price)',
                'info_unlock_price' => 100,
                'availability_status' => 'limited_stock',
                'stock_quantity' => 25,
                'min_order_quantity' => '2 Units',
                'city' => 'Pune',
                'state' => 'Maharashtra',
                'is_featured' => false,
                'seller_contact_name' => 'Nikhil Joshi',
                'seller_phone' => '+91-98230-44512',
                'seller_whatsapp' => '+919823044512',
                'seller_email' => 'nikhil.evfleet@example.com',
                'exact_address' => 'Unit 9, Chakan MIDC Phase II, Pune - 410501',
                'private_details' => "ICAT Approved Low-Speed & High-Speed variants\n3-Year Battery Warranty\nFleet GPS Tracker pre-installed.",
            ],
            [
                'user_id' => $seller1->id,
                'cat' => 'Raw Materials & Packaging',
                'sub' => 'Corrugated Boxes & Mailers',
                'title' => '5-Ply Heavy Duty E-Commerce Corrugated Boxes - Custom Size Wholesale',
                'listing_type' => 'wholesale',
                'image' => 'images/products/5-ply-heavy-duty-e-commerce-corrugated-boxes-custom-size-wholesale.jpg',
                'public_summary' => 'High-burst-factor virgin kraft 5-ply corrugated shipping cartons in standard & custom sizes. Moisture-resistant glue and clean flexo printing.',
                'price' => 24,
                'price_unit' => 'per box',
                'info_unlock_price' => 100,
                'availability_status' => 'wholesale_ready',
                'stock_quantity' => 25000,
                'min_order_quantity' => '500 Boxes',
                'city' => 'Surat',
                'state' => 'Gujarat',
                'is_featured' => false,
                'seller_contact_name' => 'Prakash Desai',
                'seller_phone' => '+91-98254-60112',
                'seller_whatsapp' => '+919825460112',
                'seller_email' => 'desai.pack@example.com',
                'exact_address' => 'Plot 112, Sachin GIDC, Surat - 394230',
                'private_details' => "Paper GSM: 150/120/120/120/150 Kraft\nBursting Strength: 18+ kg/cm2\n48-Hour Dispatch for standard sizes.",
            ],
        ];

        foreach ($products as $item) {
            $cat = $categoryMap[$item['cat']];
            $sub = $subcategoryMap[$item['sub']];
            $slug = Str::slug($item['title']);
            $oldPrice = $item['old_price'] ?? round(((float) $item['price']) * 1.4, 0);
            $sellerCompany = $item['user_id'] === $seller1->id ? $seller1->company_name : $seller2->company_name;

            Product::firstOrCreate(
                ['slug' => $slug],
                [
                    'user_id' => $item['user_id'],
                    'category_id' => $cat->id,
                    'subcategory_id' => $sub->id,
                    'title' => $item['title'],
                    'company_name' => $item['company_name'] ?? $sellerCompany,
                    'listing_type' => $item['listing_type'],
                    'image' => $item['image'],
                    'gallery' => $item['gallery'] ?? [$item['image']],
                    'public_summary' => $item['public_summary'],
                    'highlights' => $item['highlights'] ?? "Original Brand Quality\nAuthorized VardanShop Seller\n7-Day Easy Replacement",
                    'price' => $item['price'],
                    'old_price' => $oldPrice,
                    'price_unit' => $item['price_unit'],
                    'info_unlock_price' => $item['info_unlock_price'],
                    'is_available' => $item['availability_status'] !== 'out_of_stock',
                    'availability_status' => $item['availability_status'],
                    'stock_quantity' => $item['stock_quantity'],
                    'min_order_quantity' => $item['min_order_quantity'],
                    'delivery_days' => 4,
                    'city' => $item['city'],
                    'state' => $item['state'],
                    'seller_contact_name' => $item['seller_contact_name'],
                    'seller_phone' => $item['seller_phone'],
                    'seller_whatsapp' => $item['seller_whatsapp'],
                    'seller_email' => $item['seller_email'],
                    'exact_address' => $item['exact_address'],
                    'private_details' => $item['private_details'],
                    'status' => 'approved',
                    'is_featured' => $item['is_featured'],
                    'show_reviews' => true,
                    'rating_avg' => 4.4,
                    'reviews_count' => 24,
                    'meta_title' => "{$item['title']} | {$cat->name} | VardanShop",
                    'meta_description' => Str::limit($item['public_summary'], 155),
                    'meta_keywords' => "{$cat->name}, {$sub->name}, {$item['city']}, VardanShop",
                ]
            );
        }

        // Default clothes specifications for Garments & Apparel products
        Product::whereHas('category', fn ($q) => $q->where('slug', 'garments-apparel'))
            ->whereNull('sizes')
            ->get()
            ->each(function (Product $p) {
                $p->update([
                    'sizes' => ['S', 'M', 'L', 'XL', 'XXL'],
                    'material' => str_contains(strtolower($p->title), 'denim') ? 'Stretch Denim Cotton' : '100% Pure Cotton',
                    'color' => str_contains(strtolower($p->title), 'kurti') ? 'Festive Pink & Gold' : 'Classic Navy / Indigo',
                    'sleeve_pattern' => str_contains(strtolower($p->title), 'jeans') ? 'Solid Tapered Fit' : 'Full Sleeve',
                    'fit_shape' => 'Regular Fit',
                ]);
            });

        // 4 Admin-Managed Hero Banner Slides (only create if slot doesn't already exist)
        $this->seedHeroBannersAndBrands();
    }

    private function seedHeroBannersAndBrands(): void
    {
        $bannerDir = public_path('images/seed/banners');
        File::ensureDirectoryExists($bannerDir);

        $bannerDefs = [
            1 => ['#0B1F4D', '#0284c7', 'Mega Fashion & Ethnic Sale', 'Up to 50% OFF on Kurtis, Shirts & Denim • VardanShop', 'catalog?category=garments-apparel', 'images/Modern Blue Denim Fashion Banner (1).png'],
            2 => ['#0f172a', '#0ea5e9', 'Winter Season', 'Verified Brands with Direct Seller Warranty', 'catalog?category=garments-apparel', 'images/Winter Apparel Showcase Against Snowy Blue Background (1).png'],
            3 => ['#881337', '#e11d48', 'Modern Blue Shoes', 'S, M, L, XL, XXL Ready Stock • Fast 4-Day Delivery', 'catalog', 'images/Modern Blue Shoe Showcase (1).png'],
            4 => ['#064e3b', '#10b981', 'Fresh Grocery', 'Original Brand Quality & Secure Razorpay Checkout', 'catalog?category=wholesale-fmcg', 'images/Fresh Grocery Bounty Display (1).png'],
        ];

        foreach ($bannerDefs as $slot => [$c1, $c2, $heading, $sub, $urlPath, $staticFile]) {
            $rel = "images/seed/banners/banner-{$slot}.svg";
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 360">
  <defs>
    <linearGradient id="bg{$slot}" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$c1}"/>
      <stop offset="100%" stop-color="{$c2}"/>
    </linearGradient>
  </defs>
  <rect width="1200" height="360" fill="url(#bg{$slot})"/>
  <circle cx="1050" cy="60" r="140" fill="#ffffff" opacity="0.10"/>
  <circle cx="140" cy="310" r="130" fill="#ffffff" opacity="0.08"/>
  <text x="90" y="155" font-family="system-ui,Segoe UI,sans-serif" font-size="44" font-weight="800" fill="#ffffff">{$heading}</text>
  <text x="90" y="210" font-family="system-ui,Segoe UI,sans-serif" font-size="22" font-weight="500" fill="#e0f2fe">{$sub}</text>
  <rect x="90" y="245" width="210" height="48" rx="24" fill="#ffffff"/>
  <text x="195" y="276" font-family="system-ui,Segoe UI,sans-serif" font-size="16" font-weight="800" fill="{$c1}" text-anchor="middle">SHOP NOW</text>
</svg>
SVG;
            File::put(public_path($rel), $svg);
            $finalBannerImg = File::exists(public_path($staticFile)) ? $staticFile : $rel;

            if (!HomeBanner::where('slot', $slot)->exists()) {
                HomeBanner::create([
                    'slot' => $slot,
                    'title' => $heading,
                    'image' => $finalBannerImg,
                    'link_url' => url($urlPath),
                    'is_active' => true,
                ]);
            }
        }

        // Brand Logos for Marquee Strip
        $brandDir = public_path('images/seed/brands');
        File::ensureDirectoryExists($brandDir);

        $brandDefs = [
            ['Raymond Apparel', '#0B1F4D', 'RA', 1],
            ['FabIndia Ethnic', '#881337', 'FI', 2],
            ['Allen Solly', '#0c4a6e', 'AS', 3],
            ['Sony & Smart Tech', '#1e293b', 'ST', 4],
            ['Nike & Sports', '#0f766e', 'NS', 5],
            ['Vardan Select', '#0284c7', 'VS', 6],
        ];

        foreach ($brandDefs as [$name, $color, $abbr, $order]) {
            $slug = Str::slug($name);
            $rel = "images/seed/brands/{$slug}.svg";
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">
  <rect width="120" height="120" rx="26" fill="{$color}"/>
  <text x="60" y="72" font-family="system-ui,Segoe UI,sans-serif" font-size="40" font-weight="900" fill="#ffffff" text-anchor="middle">{$abbr}</text>
</svg>
SVG;
            File::put(public_path($rel), $svg);

            BrandLogo::updateOrCreate(
                ['name' => $name],
                [
                    'image' => $rel,
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }
    }

    private function createSubcategorySvg(string $slug, string $name, string $color): string
    {
        $dir = public_path('images/seed/subcategories');
        File::ensureDirectoryExists($dir);

        $palette = match ($color) {
            'rose' => ['#881337', '#e11d48'],
            'sky' => ['#0c4a6e', '#0ea5e9'],
            'emerald' => ['#064e3b', '#10b981'],
            'amber' => ['#78350f', '#d97706'],
            'orange' => ['#7c2d12', '#ea580c'],
            'teal' => ['#134e4a', '#14b8a6'],
            default => ['#0B1F4D', '#0284c7'],
        };

        $short = e(Str::limit($name, 18, ''));
        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 240">
  <defs>
    <linearGradient id="sg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$palette[0]}"/>
      <stop offset="100%" stop-color="{$palette[1]}"/>
    </linearGradient>
  </defs>
  <rect width="240" height="240" rx="28" fill="url(#sg)"/>
  <circle cx="190" cy="50" r="55" fill="#ffffff" opacity="0.12"/>
  <text x="120" y="128" font-family="system-ui,Segoe UI,sans-serif" font-size="18" font-weight="800" fill="#ffffff" text-anchor="middle">{$short}</text>
</svg>
SVG;
        $rel = 'images/seed/subcategories/' . $slug . '.svg';
        File::put(public_path($rel), $svg);
        return $rel;
    }

    private function createSeedSvgs(): void
    {
        $dir = public_path('images/seed');
        File::ensureDirectoryExists($dir);

        $svgs = [
            'real-estate-shop.svg' => ['#312e81', '#4f46e5', 'COMMERCIAL SHOP', '650 Sq.Ft • Ready Possession'],
            'real-estate-flat.svg' => ['#1e3a8a', '#2563eb', '3 BHK LUXURY FLAT', '1650 Sq.Ft • Gated Society'],
            'real-estate-warehouse.svg' => ['#334155', '#475569', 'INDUSTRIAL GODOWN', '12,000 Sq.Ft • NH-48'],
            'garments-shirts.svg' => ['#881337', '#e11d48', 'COTTON SHIRTS LOT', '100% Pure Cotton • MOQ 50'],
            'garments-kurti.svg' => ['#701a75', '#c026d3', 'JAIPURI KURTI SET', '3-Piece Ethnic • Factory Direct'],
            'garments-denim.svg' => ['#1e293b', '#0284c7', 'STRETCH DENIM JEANS', 'Tank Road Wholesale Lot'],
            'electronics-tv.svg' => ['#0c4a6e', '#0ea5e9', '43" 4K SMART LED TV', 'Dealer Bulk Pricing Available'],
            'fmcg-rice.svg' => ['#064e3b', '#10b981', '1121 BASMATI RICE', 'Mill Direct • 25 Kg Bags'],
            'machinery-pack.svg' => ['#78350f', '#d97706', 'POUCH PACKING MACHINE', 'Automatic SS-304 • 60 PPM'],
            'furniture-chair.svg' => ['#7c2d12', '#ea580c', 'ERGONOMIC OFFICE CHAIR', 'Corporate Bulk Stock'],
            'auto-ev.svg' => ['#0f172a', '#3b82f6', 'CARGO EV SCOOTER', '110 Km Range • LFP Battery'],
            'packaging-boxes.svg' => ['#134e4a', '#14b8a6', '5-PLY CARTON BOXES', '25,000+ Units In Stock'],
        ];

        foreach ($svgs as $filename => [$c1, $c2, $heading, $sub]) {
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 520">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$c1}"/>
      <stop offset="100%" stop-color="{$c2}"/>
    </linearGradient>
  </defs>
  <rect width="800" height="520" fill="url(#g)"/>
  <circle cx="690" cy="90" r="140" fill="#ffffff" opacity="0.08"/>
  <circle cx="110" cy="440" r="170" fill="#ffffff" opacity="0.07"/>
  <rect x="60" y="60" width="680" height="400" rx="28" fill="#ffffff" opacity="0.10" stroke="#ffffff" stroke-opacity="0.25" stroke-width="2"/>
  <text x="400" y="240" font-family="system-ui,Segoe UI,sans-serif" font-size="38" font-weight="800" fill="#ffffff" text-anchor="middle" letter-spacing="1">{$heading}</text>
  <text x="400" y="295" font-family="system-ui,Segoe UI,sans-serif" font-size="22" font-weight="500" fill="#e2e8f0" text-anchor="middle">{$sub}</text>
  <rect x="295" y="340" width="210" height="44" rx="22" fill="#ffffff" opacity="0.2"/>
  <text x="400" y="369" font-family="system-ui,Segoe UI,sans-serif" font-size="16" font-weight="700" fill="#ffffff" text-anchor="middle">VERIFIED STOCK</text>
</svg>
SVG;
        File::put($dir . DIRECTORY_SEPARATOR . $filename, $svg);
        }
    }
}
