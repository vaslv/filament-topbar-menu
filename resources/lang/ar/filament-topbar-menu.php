<?php

declare(strict_types=1);

return [

    'labels' => [
        'model' => 'عنصر قائمة الشريط العلوي',
        'plural_model' => 'قائمة الشريط العلوي',
        'navigation' => 'قائمة الشريط العلوي',
    ],

    'sections' => [
        'link' => 'الرابط',
        'appearance' => 'المظهر والسلوك',
        'record' => 'السجل',
    ],

    'fields' => [
        'label' => 'التسمية',
        'parent' => [
            'label' => 'العنصر الأب',
            'placeholder' => 'بدون (المستوى الأعلى)',
            'helper' => 'العناصر التي لها عنصر أب تظهر في القائمة المنسدلة للعنصر الأب.',
        ],
        'type' => [
            'label' => 'نوع الرابط',
            'options' => [
                'url' => 'رابط URL',
                'route' => 'مسار Laravel',
            ],
        ],
        'target' => [
            'label' => 'فتح في',
            'options' => [
                'self' => 'نفس علامة التبويب',
                'blank' => 'علامة تبويب جديدة',
            ],
        ],
        'url' => [
            'label' => 'الرابط',
            'placeholder' => 'https://example.com',
        ],
        'route' => [
            'label' => 'اسم المسار',
        ],
        'route_parameters' => [
            'key' => 'المعامل',
            'value' => 'القيمة',
        ],
        'icon' => [
            'label' => 'الأيقونة',
            'placeholder' => 'heroicon-o-link',
            'helper' => 'أي اسم أيقونة يدعمه Filament، مثل أيقونات Heroicon. تصفح القائمة الكاملة على :link.',
        ],
        'favicon_url' => [
            'label' => 'رابط أيقونة الموقع (favicon)',
        ],
        'favicon_data' => [
            'label' => 'أيقونة مضمَّنة',
            'upload' => 'رفع أيقونة',
            'helper' => 'تُحفظ داخل القائمة نفسها، لا على قرص. استخدمها عندما تتعذّر قراءة الأيقونة من متصفح كل زائر — موقع خلف تسجيل دخول أو خدمة داخلية فقط. الأيقونة المضمَّنة تتقدّم على رابط أيقونة الموقع.',
        ],
        'visibility' => [
            'label' => 'مرئي لـ',
            'placeholder' => 'الجميع',
            'helper' => 'يتم الحفاظ على الرؤية حسب الأدوار (مفتاح "roles") عند تعيينها مباشرة على السجل.',
            'roles' => 'مقيَّد بأدوار',
            'options' => [
                'auth' => 'المستخدمون المسجّلون فقط',
                'guest' => 'الزوار فقط',
            ],
        ],
        'hide_on_current_domain' => [
            'label' => 'إخفاء على نطاقه الخاص',
            'helper' => 'لا يظهر العنصر على الخدمة التي يطابق نطاقها نطاق الرابط — لقائمة مشتركة بين عدة خدمات.',
        ],
        'sort' => [
            'label' => 'الترتيب',
            'helper' => 'القيم الأصغر تظهر أولاً. يمكنك أيضاً سحب الصفوف في القائمة.',
        ],
        'is_active' => [
            'label' => 'مفعّل',
        ],
    ],

    'columns' => [
        'parent' => 'الأب',
        'type' => 'النوع',
        'target' => 'فتح في',
        'is_active' => 'مفعّل',
        'sort' => 'الترتيب',
        'hidden_on_current_domain' => 'مخفي على هذا النطاق',
        'hidden_on_current_domain_tooltip' => 'مخفي على هذا النطاق؛ ويظهر على بقية خدمات الأسطول.',
        'resolved_url' => 'الرابط النهائي',
        'created_at' => 'تاريخ الإنشاء',
        'updated_at' => 'تاريخ التحديث',
    ],

    'filters' => [
        'type' => 'النوع',
        'is_active' => 'مفعّل',
    ],

    'actions' => [
        'fetch_favicon' => 'جلب أيقونة الموقع',
        'fetch_favicon_tooltip' => 'تحديد أيقونة الموقع من الرابط أعلاه',
        'fetch_favicons' => 'جلب أيقونات المواقع',
        'embed_favicon' => 'جلب وتضمين',
        'embed_favicon_tooltip' => 'تنزيل أيقونة الموقع من الرابط أعلاه وحفظ الصورة نفسها',
        'clear_favicon_data' => 'إزالة',
        'export' => 'تصدير',
        'import' => 'استيراد',
        'create_table' => 'إنشاء جدول القائمة',
        'flush_cache' => 'مسح ذاكرة القائمة المؤقتة',
    ],

    'missing_table' => [
        'title' => 'جدول القائمة غير موجود',
        'description' => 'جدول القائمة غير موجود بعد على اتصال قاعدة البيانات المُعدّ — عادةً بعد تغيير FILAMENT_TOPBAR_MENU_DB_CONNECTION مباشرة. الزر أعلاه يُنشئه؛ وأي قائمة ما زالت موجودة على الاتصال الافتراضي لهذا التطبيق تُنسخ تلقائياً.',
    ],

    'import' => [
        'description' => 'ارفع ملف JSON تم تصديره سابقاً من هذه القائمة. تُضاف العناصر إلى القائمة الحالية ما لم تُفعّل خيار الاستبدال.',
        'file' => 'ملف التصدير (JSON)',
        'replace' => 'استبدال القائمة الحالية',
        'replace_helper' => 'تُحذف جميع عناصر القائمة الحالية قبل الاستيراد.',
    ],

    'notifications' => [
        'favicon_resolved' => 'تم تحديد أيقونة الموقع',
        'favicon_embedded' => 'تم تنزيل أيقونة الموقع وتضمينها',
        'favicon_not_found' => 'لم يتم العثور على أيقونة الموقع',
        'favicon_upload_rejected' => 'لم يُحفظ الملف: يجب أن يكون صورة بحجم لا يتجاوز :size',
        'enter_url_first' => 'أدخل رابطاً خارجياً أولاً',
        'favicons_resolved' => 'تم تحديد :count من أيقونات المواقع',
        'favicons_overridden' => 'في :count عنصر تتقدّم الأيقونة المضمَّنة على الرابط — وسيظل الشريط يعرضها.',
        'favicons_stopped' => 'لم تتم معالجة :count عنصر — نفد وقت الطلب. أكملها باستخدام الأمر refresh-favicons.',
        'import_success' => 'تم استيراد :count من عناصر القائمة',
        'import_invalid' => 'الملف ليس تصديراً صالحاً لقائمة الشريط العلوي',
        'cache_flushed' => 'تم مسح ذاكرة القائمة المؤقتة',
        'table_created' => 'تم إنشاء جدول القائمة',
        'table_copied' => 'تم نسخ :count من عناصر القائمة من الاتصال الافتراضي',
    ],

    'command' => [
        'disabled' => 'تحديد أيقونات المواقع معطّل (filament-topbar-menu.enable_favicons)؛ لا يوجد ما يمكن فعله.',
        'nothing_to_refresh' => 'لا توجد عناصر قائمة تحتاج إلى تحديث أيقونة الموقع.',
        'not_found' => 'غير موجود',
        'embedded' => 'مُضمَّنة (:type)',
        'resolved_summary' => 'تم تحديد :resolved من أصل :total من أيقونات المواقع.',
        'table_created' => 'تم إنشاء جدول القائمة ":table" على الاتصال ":connection".',
        'table_exists' => 'جدول القائمة ":table" موجود بالفعل على الاتصال ":connection"؛ لا يوجد ما يمكن فعله.',
        'column_added' => 'تمت إضافة العمود ":column" إلى جدول القائمة ":table".',
        'timestamps_converted' => 'تم تحويل الأعمدة :columns في جدول القائمة ":table" إلى timestamptz (القيم المخزنة قُرئت بتوقيت :timezone).',
        'copied' => 'تم نسخ :count من عناصر القائمة من الاتصال الافتراضي إلى ":connection".',
        'copy_skipped_existing' => 'تم تخطي النسخ: القائمة على ":connection" تحتوي على عناصر بالفعل؛ لن تُدمج فيها القائمة المحلية لهذا التطبيق.',
        'copy_skipped_no_dedicated' => 'تم تخطي النسخ: لا يوجد اتصال مخصص مُعدّ؛ القائمة موجودة بالفعل على الاتصال الافتراضي.',
        'copy_skipped_no_source' => 'تم تخطي النسخ: لا يوجد جدول قائمة على الاتصال الافتراضي للنسخ منه.',
    ],

    'mobile' => [
        'open' => 'فتح القائمة',
        'close' => 'إغلاق القائمة',
    ],

];
