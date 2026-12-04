<?php
$file = __DIR__ . '/../app/lang.php';
$lang = require $file;

$newEn = [
    'Offline GPS & Sync' => 'Offline GPS & Sync',
    'App Shortcut' => 'App Shortcut',
    'Install Mobile Shortcut App' => 'Install Mobile Shortcut App',
    'Offline Synced Records & GPS Locations' => 'Offline Synced Records & GPS Locations',
    'Records entered offline on mobile devices and synchronized automatically upon internet reconnection.' => 'Records entered offline on mobile devices and synchronized automatically upon internet reconnection.',
    'Total Synced:' => 'Total Synced:',
    'Search by title, type, reference, or user...' => 'Search by title, type, reference, or user...',
    'No offline synced records found yet.' => 'No offline synced records found yet.',
    'When mobile users enter data without internet, records will be queued and appear here once online.' => 'When mobile users enter data without internet, records will be queued and appear here once online.',
    'Type / Title' => 'Type / Title',
    'User / Salesman' => 'User / Salesman',
    'Offline Created' => 'Offline Created',
    'Online Synced' => 'Online Synced',
    'GPS Location' => 'GPS Location',
    'Status / Ref' => 'Status / Ref',
    'Accuracy:' => 'Accuracy:',
    'No GPS (Location disabled/pending)' => 'No GPS (Location disabled/pending)',
    'View Data' => 'View Data',
    'Offline Submission Payload' => 'Offline Submission Payload',
    'Anonymous / App' => 'Anonymous / App',
];

$newUr = [
    'Offline GPS & Sync' => 'آف لائن GPS و سنک',
    'App Shortcut' => 'موبائل ایپ',
    'Install Mobile Shortcut App' => 'موبائل شارٹ کٹ ایپ انسٹال کریں',
    'Offline Synced Records & GPS Locations' => 'آف لائن ریکارڈز اور GPS لوکیشنز',
    'Records entered offline on mobile devices and synchronized automatically upon internet reconnection.' => 'موبائل پر انٹرنیٹ کے بغیر کیا گیا اندراج، جو انٹرنیٹ آنے پر خودکار طور پر لوکیشن سمیت سنک ہوا ہے۔',
    'Total Synced:' => 'کل سنک شدہ:',
    'Search by title, type, reference, or user...' => 'عنوان، قسم، حوالہ یا صارف سے تلاش کریں...',
    'No offline synced records found yet.' => 'ابھی تک کوئی آف لائن سنک شدہ ریکارڈ نہیں ملا۔',
    'When mobile users enter data without internet, records will be queued and appear here once online.' => 'جب فیلڈ اسٹاف بغیر انٹرنیٹ کے ڈیٹا درج کرے گا تو وہ یہاں لوکیشن کے ساتھ نظر آئے گا۔',
    'Type / Title' => 'قسم / عنوان',
    'User / Salesman' => 'صارف / سیلزمین',
    'Offline Created' => 'آف لائن وقت',
    'Online Synced' => 'آن لائن سنک وقت',
    'GPS Location' => 'GPS لوکیشن',
    'Status / Ref' => 'اسٹیٹس / ریفرنس',
    'Accuracy:' => 'درستگی:',
    'No GPS (Location disabled/pending)' => 'GPS دستیاب نہیں (پینڈنگ)',
    'View Data' => 'ڈیٹا دیکھیں',
    'Offline Submission Payload' => 'آف لائن ڈیٹا تفصیلات',
    'Anonymous / App' => 'ایپ / نامعلوم',
];

$newRoman = [
    'Offline GPS & Sync' => 'Offline GPS & Sync',
    'App Shortcut' => 'Mobile App',
    'Install Mobile Shortcut App' => 'Mobile Shortcut App Install Karein',
    'Offline Synced Records & GPS Locations' => 'Offline Records aur GPS Locations',
    'Records entered offline on mobile devices and synchronized automatically upon internet reconnection.' => 'Mobile par bina internet record kiya gaya data jo internet aane par GPS location ke sath sync hua.',
    'Total Synced:' => 'Total Synced:',
    'Search by title, type, reference, or user...' => 'Title, type, reference ya user se search karein...',
    'No offline synced records found yet.' => 'Abhi tak koi offline sync record nahi mila.',
    'When mobile users enter data without internet, records will be queued and appear here once online.' => 'Jab mobile par bina internet data entry hogi to wo yahan show hoga.',
    'Type / Title' => 'Type / Title',
    'User / Salesman' => 'User / Salesman',
    'Offline Created' => 'Offline Created',
    'Online Synced' => 'Online Synced',
    'GPS Location' => 'GPS Location',
    'Status / Ref' => 'Status / Ref',
    'Accuracy:' => 'Accuracy:',
    'No GPS (Location disabled/pending)' => 'GPS pending / disabled',
    'View Data' => 'Data Dekhein',
    'Offline Submission Payload' => 'Offline Data Payload',
    'Anonymous / App' => 'App / Unknown',
];

foreach ($newEn as $k => $v) { $lang['en'][$k] = $v; }
foreach ($newUr as $k => $v) { $lang['ur'][$k] = $v; }
foreach ($newRoman as $k => $v) { $lang['roman'][$k] = $v; }

file_put_contents($file, "<?php\nreturn " . var_export($lang, true) . ";\n");
echo "Translations merged successfully\n";
