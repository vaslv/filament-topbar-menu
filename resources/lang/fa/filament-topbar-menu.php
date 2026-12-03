<?php

declare(strict_types=1);

return [

    'labels' => [
        'model' => 'آیتم منوی نوار بالا',
        'plural_model' => 'منوی نوار بالا',
        'navigation' => 'منوی نوار بالا',
    ],

    'sections' => [
        'link' => 'پیوند',
        'appearance' => 'ظاهر و رفتار',
        'record' => 'رکورد',
    ],

    'fields' => [
        'label' => 'برچسب',
        'parent' => [
            'label' => 'آیتم والد',
            'placeholder' => 'هیچ‌کدام (سطح بالا)',
            'helper' => 'آیتم‌های دارای والد در منوی کشویی والد نمایش داده می‌شوند.',
        ],
        'type' => [
            'label' => 'نوع پیوند',
            'options' => [
                'url' => 'URL',
                'route' => 'مسیر Laravel',
            ],
        ],
        'target' => [
            'label' => 'باز شدن در',
            'options' => [
                'self' => 'همان زبانه',
                'blank' => 'زبانه جدید',
            ],
        ],
        'url' => [
            'label' => 'URL',
            'placeholder' => 'https://example.com',
        ],
        'route' => [
            'label' => 'نام مسیر',
        ],
        'route_parameters' => [
            'key' => 'پارامتر',
            'value' => 'مقدار',
        ],
        'icon' => [
            'label' => 'آیکون',
            'placeholder' => 'heroicon-o-link',
            'helper' => 'هر نام آیکونی که Filament پشتیبانی می‌کند، مثلاً یک Heroicon. فهرست کامل را در :link ببینید.',
        ],
        'favicon_url' => [
            'label' => 'آدرس فاوآیکون',
        ],
        'favicon_data' => [
            'label' => 'فاوآیکون تعبیه‌شده',
            'upload' => 'بارگذاری آیکون',
            'helper' => 'در خودِ منو ذخیره می‌شود، نه روی دیسک. زمانی از آن استفاده کنید که آیکون از مرورگر همهٔ بازدیدکنندگان در دسترس نیست — سایتی پشت ورود به حساب یا سرویسی صرفاً داخلی. آیکون تعبیه‌شده بر آدرس فاوآیکون اولویت دارد.',
        ],
        'visibility' => [
            'label' => 'قابل مشاهده برای',
            'placeholder' => 'همه',
            'helper' => 'نمایش بر اساس نقش (کلید «roles») هنگام تنظیم مستقیم روی رکورد حفظ می‌شود.',
            'roles' => 'محدود به نقش‌ها',
            'options' => [
                'auth' => 'فقط کاربران واردشده',
                'guest' => 'فقط مهمانان',
            ],
        ],
        'hide_on_current_domain' => [
            'label' => 'پنهان کردن در دامنه خودش',
            'helper' => 'این مورد در سرویسی که دامنه‌اش با دامنه پیوند یکسان است نمایش داده نمی‌شود — برای منوی مشترک چند سرویس.',
        ],
        'sort' => [
            'label' => 'ترتیب',
            'helper' => 'مقادیر کوچک‌تر ابتدا نمایش داده می‌شوند. همچنین می‌توانید ردیف‌ها را در فهرست بکشید.',
        ],
        'is_active' => [
            'label' => 'فعال',
        ],
    ],

    'columns' => [
        'parent' => 'والد',
        'type' => 'نوع',
        'target' => 'باز شدن در',
        'is_active' => 'فعال',
        'sort' => 'ترتیب',
        'hidden_on_current_domain' => 'در این دامنه پنهان است',
        'hidden_on_current_domain_tooltip' => 'در این دامنه پنهان است؛ در سایر سرویس‌های ناوگان دیده می‌شود.',
        'resolved_url' => 'پیوند نهایی',
        'created_at' => 'تاریخ ایجاد',
        'updated_at' => 'تاریخ به‌روزرسانی',
    ],

    'filters' => [
        'type' => 'نوع',
        'is_active' => 'فعال',
    ],

    'actions' => [
        'fetch_favicon' => 'دریافت فاوآیکون',
        'fetch_favicon_tooltip' => 'تشخیص فاوآیکون از URL بالا',
        'fetch_favicons' => 'دریافت فاوآیکون‌ها',
        'embed_favicon' => 'دریافت و تعبیه',
        'embed_favicon_tooltip' => 'دریافت فاوآیکون از آدرس بالا و ذخیرهٔ خودِ تصویر',
        'clear_favicon_data' => 'حذف',
        'export' => 'برون‌بری',
        'import' => 'درون‌ریزی',
        'create_table' => 'ایجاد جدول منو',
        'flush_cache' => 'پاک‌سازی حافظهٔ نهان منو',
    ],

    'missing_table' => [
        'title' => 'جدول منو یافت نشد',
        'description' => 'جدول منو هنوز روی اتصال پایگاه‌داده پیکربندی‌شده وجود ندارد — معمولاً بلافاصله پس از تغییر FILAMENT_TOPBAR_MENU_DB_CONNECTION. دکمه بالا آن را ایجاد می‌کند؛ منویی که هنوز روی اتصال پیش‌فرض این برنامه باشد به‌صورت خودکار کپی می‌شود.',
    ],

    'import' => [
        'description' => 'یک فایل JSON که قبلاً از این منو برون‌بری شده است بارگذاری کنید. آیتم‌ها به منوی موجود افزوده می‌شوند مگر اینکه گزینه جایگزینی را فعال کنید.',
        'file' => 'فایل برون‌بری (JSON)',
        'replace' => 'جایگزینی منوی فعلی',
        'replace_helper' => 'همه آیتم‌های موجود منو پیش از درون‌ریزی حذف می‌شوند.',
    ],

    'notifications' => [
        'favicon_resolved' => 'فاوآیکون تشخیص داده شد',
        'favicon_embedded' => 'فاوآیکون دریافت و تعبیه شد',
        'favicon_not_found' => 'فاوآیکونی یافت نشد',
        'favicon_upload_rejected' => 'فایل ذخیره نشد: باید تصویری با حجم حداکثر :size باشد',
        'enter_url_first' => 'ابتدا یک URL خارجی وارد کنید',
        'favicons_resolved' => ':count فاوآیکون تشخیص داده شد',
        'favicons_overridden' => 'در :count مورد، آیکون تعبیه‌شده بر پیوند اولویت دارد — نوار بالا همان را نشان می‌دهد.',
        'favicons_stopped' => ':count مورد پردازش نشد — زمان درخواست به پایان رسید. آن‌ها را با دستور refresh-favicons کامل کنید.',
        'import_success' => ':count آیتم منو درون‌ریزی شد',
        'import_invalid' => 'این فایل یک برون‌بری معتبر از منوی نوار بالا نیست',
        'import_failed' => 'درون‌ریزی ناموفق بود — هیچ چیزی تغییر نکرد. خطا ثبت شد.',
        'cache_flushed' => 'حافظهٔ نهان منو پاک شد',
        'table_created' => 'جدول منو ایجاد شد',
        'table_copied' => ':count آیتم منو از اتصال پیش‌فرض کپی شد',
    ],

    'command' => [
        'disabled' => 'تشخیص فاوآیکون غیرفعال است (filament-topbar-menu.enable_favicons)؛ کاری برای انجام نیست.',
        'nothing_to_refresh' => 'هیچ آیتم منویی به تازه‌سازی فاوآیکون نیاز ندارد.',
        'not_found' => 'یافت نشد',
        'embedded' => 'تعبیه شد (:type)',
        'resolved_summary' => ':resolved از :total فاوآیکون تشخیص داده شد.',
        'stopped' => ':count مورد امتحان نشد — زمان --timeout تمام شد. برای تکمیل، فرمان را دوباره اجرا کنید.',
        'table_created' => 'جدول منو «:table» روی اتصال «:connection» ایجاد شد.',
        'table_exists' => 'جدول منو «:table» از قبل روی اتصال «:connection» وجود دارد؛ کاری برای انجام نیست.',
        'column_added' => 'ستون ":column" به جدول منوی ":table" افزوده شد.',
        'timestamps_converted' => 'ستون\u200cهای :columns جدول منوی ":table" به timestamptz تبدیل شدند (مقادیر ذخیره\u200cشده با منطقهٔ زمانی :timezone خوانده شدند).',
        'copied' => ':count آیتم منو از اتصال پیش‌فرض به «:connection» کپی شد.',
        'copy_skipped_existing' => 'کپی انجام نشد: منوی روی «:connection» از قبل آیتم دارد؛ منوی محلی این برنامه با آن ادغام نمی‌شود.',
        'copy_skipped_no_dedicated' => 'کپی انجام نشد: اتصال اختصاصی پیکربندی نشده است؛ منو از قبل روی اتصال پیش‌فرض قرار دارد.',
        'copy_skipped_no_source' => 'کپی انجام نشد: روی اتصال پیش‌فرض جدول منویی برای کپی وجود ندارد.',
    ],

    'mobile' => [
        'open' => 'باز کردن منو',
        'close' => 'بستن منو',
    ],

];
