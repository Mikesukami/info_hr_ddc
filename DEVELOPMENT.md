# แผนที่โค้ดสำหรับผู้เริ่มต้น

## ตั้งระยะเวลา Session

แก้เฉพาะ config/local.php ค่าสองตัวนี้เป็นวินาที:

    "session_idle_seconds" => 30 * 60,       // ว่างเกิน 30 นาที
    "session_max_seconds" => 8 * 60 * 60,    // อายุรวมเกิน 8 ชั่วโมง

ถ้าต้องการ 1 ชั่วโมงและ 12 ชั่วโมง ให้เปลี่ยนเป็น 60 * 60 และ 12 * 60 * 60
ค่าเดิมยังคงเป็น 30 นาที/8 ชั่วโมง ไม่ต้องแก้ DB และไม่ต้องนำเข้า SQL ใหม่

session_expired() ใน app/bootstrap.php ตรวจเวลาปัจจุบันลบ last_seen และ login_at
ทุกคำขอที่เข้าหน้าระบบ หากเกินอย่างใดอย่างหนึ่ง current_user() จะล้างการเข้าใช้งาน
และให้ login ใหม่ ไม่มีตัวนับถอยหลังคอยสั่งออกจากระบบในเบราว์เซอร์ตลอดเวลา
การเปิดหน้า/ค้นหา/บันทึกที่ส่งถึง PHP ต่อเวลา last_seen แต่ไม่เปลี่ยน login_at
การเลื่อนหน้าหรือพิมพ์ฟอร์มโดยยังไม่ส่งข้อมูลจึงไม่ต่อเวลา

ไฟล์ session อาจยังอยู่หลังหมดอายุ การลบไฟล์เก่าเป็นงานเก็บกวาดของ PHP
ส่วนการอนุญาตให้ใช้ระบบตรวจด้วยเวลาข้างต้น ไม่ได้รอให้ไฟล์ถูกลบ

## รูปแบบโค้ด

จัด PHP/JavaScript/CSS ให้แยกบล็อก เงื่อนไข และสมาชิก array ลงหลายบรรทัด
SQL ยาวแยกเป็นข้อความหลายบรรทัดแบบ nowdoc เพื่อแยกคำสั่ง SQL ออกจากค่าที่ส่งเข้าไป:

    query(
        <<<'SQL'
        SELECT id, name
        FROM users
        WHERE id = ?
        SQL,
        [$id]
    );

ส่วนระหว่าง SQL เป็นข้อความคำสั่ง ส่วน [$id] เป็นค่าที่ PDO ผูกเข้ากับ ?
การจัดบรรทัดไม่เปลี่ยนเงื่อนไขสิทธิ์หรือโครงสร้างฐานข้อมูล
ข้อมูลฟอนต์ที่ฝังใน assets/app.css เป็นข้อความ base64 ซึ่งยาวตามรูปแบบไฟล์

## เริ่มอ่านตรงไหน

เริ่มที่ **index.php** ซึ่งเป็นประตูของทุกหน้า PHP ทำงานใหม่ทุกครั้งที่เบราว์เซอร์ส่ง request เมื่อทำเสร็จจะส่ง HTML หรือ redirect กลับไป ต่างจาก Node.js ที่เราอาจเปิด server process และกำหนด route ใน Express เอง

ลำดับงาน:

    เบราว์เซอร์
      → index.php
      → bootstrap.php ตั้งค่า session / PDO / ตัวช่วย
      → routes.php ตรวจสิทธิ์ของหน้าและคำสั่ง
      → GET: views/layout.php → views/content.php → หน้าจอที่เลือก
      → POST: ฟังก์ชัน *_action → ตรวจข้อมูล → บันทึก DB → redirect

**GET** ใช้เปิดหน้า/ค้นหา เช่น index.php?page=settings&group=country
**POST** ใช้เปลี่ยนข้อมูล เช่น action=reference_create ไม่ใช้ GET เพื่อเปิด/ปิดหรือลบข้อมูล

## แต่ละไฟล์ทำอะไร

| ไฟล์ | หน้าที่ / จุดที่ควรหา |
|---|---|
| config/local.php | ข้อมูลเชื่อมต่อฐานและ URL ของเครื่องนี้ |
| index.php | รับ request ตรวจผู้ใช้/สิทธิ์/CSRF แล้วเรียกงานที่ตรง action |
| app/routes.php | รายชื่อหน้าและคำสั่งที่แต่ละบทบาทใช้ได้ |
| app/bootstrap.php | db, query, row, rows, transaction, session, h และ validation ทั่วไป |
| app/auth.php | สมัคร เข้าใช้ เปลี่ยนรหัสผ่าน อนุมัติ และ reset |
| app/references.php | กลุ่มอ้างอิง อ่านต้นไม้หน่วยงาน เพิ่ม/เปิด/ปิด ตรวจกลุ่ม id |
| app/records.php | SQL อ่านแฟ้ม ตัวกรอง แบ่งหน้า ตรวจฟอร์ม และบันทึกเรื่อง/ช่วง |
| app/view_helpers.php | สร้างช่องกรอก ปุ่ม แบบฟอร์ม CSRF และ pagination |
| app/views/layout.php | โครง HTML หลัก sidebar และ header |
| app/views/content.php | เลือกฟังก์ชันหน้าจอตาม page |
| app/views/settings.php | HTML หน้าข้อมูลอ้างอิงและประเภทการบันทึก |
| app/views/records.php | HTML ทะเบียน แฟ้ม แบบฟอร์ม และรายงาน |
| app/views/admin.php | HTML ผู้ใช้และประวัติ |
| app/views/auth.php | HTML login / register / password |
| app/export.php | CSV ใช้ตัวกรองจากทะเบียน |
| assets/app.js | พับเมนู สลับฟอร์มใน/ต่างประเทศ และรายละเอียดประเภท |
| assets/server.css | CSS ที่ปรับเพิ่มจากรูปแบบหลักใน app.css |
| database/install.sql | โครงสร้างและข้อมูลเริ่มต้น สำหรับติดตั้งใหม่ |

## ตัวอย่างการอ่านและบันทึก

ฟังก์ชันใน bootstrap.php ห่อ PDO ไว้:

    $item = row('SELECT * FROM reference_values WHERE id = ?', [$id]);
    $items = rows('SELECT * FROM reference_values WHERE group_name = ?', ['country']);
    query('UPDATE reference_values SET active = ? WHERE id = ?', [0, $id]);

row คืนหนึ่งแถวหรือ null, rows คืนรายการหลายแถว, query คืน PDOStatement ทุกค่าจากผู้ใช้ส่งผ่าน ? และ array ไม่ต่อชื่อหรือข้อความจาก POST ลง SQL เอง

ในงานจริงให้ใช้ฟังก์ชัน *_action ที่มีการตรวจสิทธิ์ ตรวจข้อมูล และ audit ครบ ตัวอย่าง UPDATE ข้างบนเป็นเพียงการอธิบาย PDO ไม่ใช่ action สำเร็จรูป

ตัวอย่างเพิ่มประเทศ:

1. settings.php สร้างฟอร์มด้วย form_start('reference_create') ซึ่งใส่ CSRF ให้
2. ฟอร์มส่ง group=country และ label ไป index.php
3. index.php ตรวจว่าบทบาทอยู่ใน routes.php และ CSRF ถูกต้อง
4. reference_create_action() ใน references.php ตรวจกลุ่ม ชื่อซ้ำ และหน่วยงานแม่
5. transaction() บันทึก reference_values และ audit_logs พร้อมกัน หากผิดพลาดจะ rollback
6. redirect กลับหน้า settings เพื่อป้องกันกด refresh แล้วบันทึกซ้ำ

ใน view ใช้ h($value) ก่อนแสดงข้อมูลของผู้ใช้ เพื่อไม่ให้ข้อความถูกตีความเป็น HTML/JavaScript ส่วน old() ช่วยคืนค่าฟอร์มเมื่อกรอกผิด

## โครงสร้างหน่วยงานและประเทศ

reference_values ใช้กลุ่ม org, personnel, position, level, country อยู่ตารางเดียวกัน

- parent_id: id หน่วยงานแม่ เฉพาะกลุ่ม org; NULL คือสำนัก/กอง
- org_depth: 0 = สำนัก/กอง, 1–5 = ต่ำกว่าสำนัก/กองตามจำนวนระดับ
- หน่วยงานลูกชื่อซ้ำกันต่างแม่ได้ แต่ชื่อซ้ำภายใต้แม่เดียวกันไม่ได้
- กลุ่มอื่นไม่มีแม่ และชื่อซ้ำในกลุ่มเดียวกันไม่ได้
- ไม่เปิดให้ย้ายแม่/เปลี่ยนชื่อในรุ่นนี้ เพื่อไม่เปลี่ยนความหมายของเรื่องที่อ้างอิงอยู่
- ปิดแม่ต้องปิดลูกก่อน เปิดลูกต้องเปิดแม่ก่อน ไม่ลบแถวที่มีคนอ้างอิง

ตัวอย่าง: สถาบันบำราศฯ (0) → กลุ่มการพยาบาล (1) → กลุ่มงานผู้ป่วยใน (2) → หอผู้ป่วย (3)

leave_cases.org_id ชี้เฉพาะสำนัก/กองระดับ 0 และ country_id ชี้รายการกลุ่ม country เมื่อไปต่างประเทศ ฟอร์มยังเป็นราย case มีชื่อบุคคลในแฟ้ม ไม่สร้างทะเบียนบุคคลหรือช่องวันเกิด/เลขที่ตำแหน่ง

**สำหรับอนาคต:** org ตามกฎหมายและ org_ass ตามปฏิบัติเป็นความสัมพันธ์สองแบบที่ชี้ต้นไม้หน่วยงานชุดเดียวกัน ไม่ต้องทำสำเนาสำนัก/กองสองชุด เมื่อเริ่มระบบบุคคลค่อยเพิ่มตารางประวัติการสังกัด เช่น person_id, org_id, org_ass_id, วันที่เริ่ม/สิ้นสุด โดยทั้งสอง id ชี้ระดับที่ต้องการได้ รุ่นนี้ยังไม่เพิ่มตารางหรือเก็บข้อมูลบุคคลเหล่านั้น

## การปิดใช้งานกับข้อมูลเก่า

ฟอร์มใหม่เลือกเฉพาะ active=1 ส่วนแฟ้มเก่าจะแสดงค่าเดิมที่ปิดแล้วพร้อมคำกำกับ และยอมให้คงค่านั้นไว้เมื่อแก้รายละเอียดอื่น หากเปลี่ยนค่าใหม่ต้องเลือกที่ active เท่านั้น เซิร์ฟเวอร์ตรวจ id/กลุ่ม/ระดับด้วย ไม่พึ่งรายการ dropdown อย่างเดียว

## เมื่อต้องเพิ่มฟีเจอร์

1. กำหนดสิทธิ์ใน routes.php ก่อน แล้วเพิ่มการเรียก action ใน index.php
2. แยกโค้ดฐานข้อมูลและกฎการบันทึกออกจากไฟล์ view เช่น references.php กับ views/settings.php
3. ใช้ validation, transaction, audit และ CSRF ของเดิม
4. หากเพิ่มกลุ่มอ้างอิงใหม่ ให้เพิ่มใน REFERENCE_GROUPS แล้วเชื่อมฟอร์มที่ใช้กลุ่มนั้น ไม่ต้องเพิ่มตารางสำหรับรายการชื่อทั่วไป
5. หลังรอบตั้งโครงสร้างนี้ การเปลี่ยน DB ให้ทำไฟล์ migration เฉพาะการเปลี่ยนแปลง ห้ามลบฐาน/import install.sql ซ้ำเมื่อมีข้อมูลจริง

การจัดบรรทัดไฟล์ PHP เดิมตรวจเทียบ token ก่อน/หลังเพื่อคงพฤติกรรมเดิม ส่วนงานใหม่มี comment อธิบายกฎที่สำคัญ ทดสอบแยกจากฐานใช้งานจริง

## ข้อมูลส่วนบุคคลของผู้ใช้

- app/user_profiles.php: ตรวจข้อมูลร่วมกับการสมัคร และบันทึกข้อมูลส่วนตัวใน transaction
- app/views/profile.php: สร้างชุดช่องกรอกเดียวกันสำหรับสมัคร/แก้ไขข้อมูล พร้อมหน้าข้อมูลส่วนตัว
- app/routes.php: profile/profile_save ใช้ได้ทุกบทบาท; user_profile/user_profile_save เฉพาะ Super Admin
- index.php: ตรวจสิทธิ์และ CSRF ก่อนเรียกบริการ และคืนฟอร์มพร้อมค่าที่กรอกเมื่อข้อมูลไม่ผ่าน
- database/upgrade_user_profiles.sql: ปรับฐานเดิมครั้งเดียวโดยไม่ลบข้อมูล

users เก็บ title, first_name, last_name, national_id, email, org_id และ profile_version เพิ่มจากเดิม
name ยังคงเป็นชื่อเต็มสำหรับจุดแสดงผลเดิมและประวัติ ทุกครั้งที่บันทึกโปรไฟล์จะประกอบจากสามช่องชื่อ
ผู้ใช้เดิมมีช่องแยกชื่อว่างไว้ก่อน ไม่เดาแยกจาก name เพราะคำนำหน้าและชื่ออาจมีหลายคำ
org_id อ้างอิง reference_values; บริการตรวจว่าตรงกลุ่ม org และเป็นระดับสำนัก/กองด้วย

การลบข้อมูลอ้างอิง: `reference_delete` และ `type_delete` ใน app/routes.php ให้เฉพาะ superAdmin
index.php ตรวจสิทธิ์และ CSRF แล้วเรียก reference_delete_action() ใน app/references.php
action ล็อกแถว ตรวจรายการที่ใช้งานและหน่วยงานลูก แล้ว DELETE พร้อม audit ใน transaction เดียว
หากเขียนประวัติไม่สำเร็จจะ rollback การลบ; Foreign Key ยังป้องกันการลบแถวที่ถูกใช้
หลักสูตรใน leave_cases เก็บชื่อเป็น snapshot จึงตรวจ course เทียบ label เพิ่มด้วย
ปุ่มอยู่ app/views/settings.php และใช้ modal ร่วมใน assets/ui.js ก่อนส่ง delete_confirmed=1
ค่านี้ยืนยันขั้นตอน UI เท่านั้น สิทธิ์และ CSRF ฝั่ง PHP เป็นตัวป้องกันจริง
profile_version ใช้ตรวจการแก้ไขพร้อมกัน แยกจาก session_version ซึ่งใช้ยกเลิก session
profile_save ใช้ id จากผู้ใช้ที่เข้าสู่ระบบเท่านั้น ไม่เชื่อ id ที่ส่งใน POST
UPDATE ระบุเฉพาะช่องส่วนตัว จึงไม่สามารถเปลี่ยนสิทธิ์/สถานะจากฟอร์มนี้
national_id มี UNIQUE ในฐานข้อมูล และบริการแปลงกรณีข้อมูลซ้ำเป็นข้อความที่ผู้ใช้เข้าใจได้
ประวัติ user_profile_updated เก็บ changed_fields เท่านั้น ไม่ทำสำเนาเลขบัตรหรือข้อมูลติดต่อ
# หน้าแจ้งข้อผิดพลาด

- `app/error_page.php`: ฟังก์ชัน `abort_page(status, message)` หยุดการทำงานและแสดงหน้า error; `render_error_page()` ใช้ใน catch
- `app/views/error.php` และ `assets/error-page.css`: HTML และรูปแบบของหน้า error ไม่เชื่อมฐานข้อมูล
- `error.php`: จุดรับ error จากเว็บเซิร์ฟเวอร์ รองรับ 401, 403, 404, 405, 422, 429, 500 และ 503
- `.htaccess`: เส้นทางที่ไม่มีไฟล์จริงส่งไปหน้า 404; กฎป้องกันไฟล์ระบบยังคงเดิม

กรณี Apache ปฏิเสธคำขอก่อนถึง PHP (เช่น เปิดไฟล์ config โดยตรง) หากต้องการใช้หน้าเดียวกัน ให้เพิ่ม ErrorDocument ใน `.htaccess` โดยใช้ path เว็บที่ติดตั้งจริง ตัวอย่างเมื่อโฟลเดอร์ชื่อ `study leave`:

```apache
ErrorDocument 401 /study%20leave/error.php
ErrorDocument 403 /study%20leave/error.php
ErrorDocument 404 /study%20leave/error.php
ErrorDocument 500 /study%20leave/error.php
ErrorDocument 503 /study%20leave/error.php
```

หากย้ายไป `info_hr_ddc` ให้เปลี่ยน prefix เป็น `/info_hr_ddc/`; หากติดตั้งที่ root domain ใช้ `/error.php` โดยตรง ไม่ใช้ URL เต็ม เพราะต้องรักษารหัส HTTP เดิม การล่มของ Apache/PHP เองต้องกำหนด error page ที่เว็บเซิร์ฟเวอร์เพิ่มเติม
# หลักสูตรหลักและรุ่นฝึกอบรม

- `reference_values` กลุ่ม `course` เก็บหลักสูตรหลักเพียงรายการเดียว ไม่สร้างข้อมูลอ้างอิงตามรุ่น
- `leave_cases.course_id` เชื่อมหลักสูตร; `course` เก็บชื่อ ณ เวลาบันทึก; `course_batch` เก็บรุ่นแบบข้อความไม่บังคับ (สูงสุด 50 ตัวอักษร)
- `course_reference_input()` ใน `app/references.php` คืนรหัสและชื่อร่วมกัน ตรวจกลุ่มและสถานะจาก DB และเก็บ snapshot เดิมเมื่อยังเลือกหลักสูตรเดิม
- `metadata_input()` ใน `app/records.php` ตรวจและบันทึกรุ่น; สำหรับลาศึกษาจะล้างข้อมูลหลักสูตรและรุ่นที่ไม่เกี่ยวข้อง
- `course_display()` รวมชื่อกับรุ่นในการแสดงทะเบียน/เรื่องโดยสังเขป; `course_report_sql()` จัดกลุ่มด้วยรหัสหลักสูตรและนับ DISTINCT แฟ้มในแต่ละปีเพื่อไม่ให้หลายช่วงถูกนับซ้ำ
- ข้อมูลเก่าที่ยังไม่มีรหัสคงใช้ชื่อเดิมได้ การย้ายข้อมูลจับคู่เฉพาะชื่อที่ตรงกัน ไม่แยกข้อความรุ่นโดยเดา; หน้าแก้ไขแฟ้มใช้แก้การจับคู่และรุ่นได้
- เปลี่ยนชื่อข้อมูลอ้างอิงภายหลังไม่เปลี่ยนชื่อในแฟ้มเดิม; รายงานกลุ่มใช้ชื่อหลักสูตรปัจจุบันจากข้อมูลอ้างอิง
# การลบแฟ้มและรายการประวัติการลา

- `app/routes.php` อนุญาต `entry_delete` / `case_delete` เฉพาะ Super Admin และ `record_delete_action()` ตรวจสิทธิ์ซ้ำ
- `index.php` ตรวจ CSRF และเรียก action; เมื่อ validation ผิดกลับหน้า detail/registry พร้อมข้อความ
- action ตรวจ `delete_confirmed`, ล็อกแฟ้มผ่าน `lock_case()` พร้อมตรวจ revision แล้วล็อกรายการในแฟ้มก่อนลบ
- ลบช่วงต้องเหลืออย่างน้อยหนึ่งช่วง และวันรายงานตัวกลับต้องไม่อยู่ก่อนช่วงที่เหลือ ไม่เรียง ordinal ใหม่เพื่อรักษาหมายเลขประวัติ
- ลบ terminal ไม่ต้องแก้สถานะคงที่: `case_select()` คำนวณจากช่วงที่เหลืออยู่แล้ว ส่วนลบทั้งแฟ้มลบลูกก่อนแม่เพื่อรักษา FK
- DELETE และ audit อยู่ใน transaction เดียวกัน; `audit_logs` ไม่ถูกลบ และเก็บ snapshot แฟ้ม/รายการก่อนลบ หาก audit ล้มเหลว DELETE จะ rollback
- `record_delete_form()` สร้างปุ่มเฉพาะ Super Admin; `assets/ui.js` อธิบายผลและตั้งค่าการยืนยันเฉพาะเมื่อกดยืนยันใน modal
# โมดูลผู้บริหาร ระยะ 2

| ส่วน | หน้าที่ |
|---|---|
| `app/executives.php` | SQL อ่านข้อมูล / ตรวจ input / transaction บันทึกและลบ / คำนวณระยะเวลา |
| `app/views/executives.php` | หน้ารายการ รายบุคคล ฟอร์มบุคคล และฟอร์มประวัติดำรงตำแหน่ง |
| `assets/executives.css` | ขนาดและ layout เฉพาะโมดูล ใช้ UI/datepicker/dropdown เดิม |
| `database/upgrade_executives_core.sql` | เพิ่ม executives และ executive_career_history โดยไม่แก้ข้อมูลเดิม |

Flow: `index.php` ตรวจ Login/role/CSRF → action ใน executives.php → validate → transaction + lock revision → INSERT/UPDATE/DELETE + audit → redirect → view

- ข้อมูลผู้บริหารไม่ใช่บัญชี users; FK created_by/updated_by ใช้เพื่อระบุผู้ทำรายการเท่านั้น
- ทุกหน้าใหม่กำหนด role ใน routes.php และทุก action ตรวจ role ซ้ำ; หน้าฟอร์มตรวจสิทธิ์ซ้ำใน view
- การแก้ประวัติใช้ executive_id + entry_id ตรวจคู่กัน ป้องกันแก้รายการข้ามบุคคล และเพิ่ม revision ของบุคคลทุกครั้ง
- เลขบัตรเป็น CHAR(13) nullable/unique ภายในโมดูล ไม่ใช้ชื่อเป็น unique key; บังคับเพียงรูปแบบ ไม่ถือเป็นการยืนยันตัวบุคคล
- ไม่เก็บอายุ/อายุราชการ/ระยะเวลาค้างในตาราง ไม่คำนวณวันเกษียณอัตโนมัติ
- ประวัติหน่วยงาน/กรมในอดีตเก็บข้อความ รองรับข้อมูลที่ไม่มีใน reference_values
- Audit ของข้อมูลบุคคลเก็บรายชื่อช่องที่เปลี่ยน ไม่ทำสำเนาเลขบัตร/การศึกษาทั้งชุด; การลบบุคคลเก็บรหัส ชื่อ และจำนวนรายการที่ลบ ไม่ใช่ระบบกู้คืน
- Audit ของประวัติดำรงตำแหน่งเก็บข้อมูลก่อน/หลังตามงานเดิม ต้องอยู่ภายใต้นโยบาย retention ของหน่วยงาน
- ตารางใหม่ตรวจเฉพาะหน้า/คำสั่งโมดูล ไม่ query จากหน้าลาเดิม เพื่อไม่ทำให้ระบบลาใช้ไม่ได้ขณะยังไม่ Import SQL
- รูปภาพ / นำเข้า Excel / เชื่อมลา / กรอบตำแหน่งรายงาน / PDF/Word ยังรออนุญาตระยะถัดไป ไม่เพิ่ม dependency GD/ZIP ในระยะนี้

# โมดูลผู้บริหาร ระยะ 3

- `app/xlsx_reader.php`: ตัวอ่าน XLSX ขอบเขตจำกัด ใช้ PHP ZIP/DOM ที่เครื่อง Server เปิดไว้ ไม่ extract ZIP ลง disk ไม่รันสูตร ปฏิเสธ DTD/entity/external relationships และจำกัดขนาด XML/จำนวนเซลล์
- `app/executive_import.php`: upload จริงผ่าน `is_uploaded_file` → ชื่อไฟล์สุ่มใน storage → mapping whitelist → validate ด้วยชุดเดียวกับฟอร์ม → preview เฉพาะข้อมูลที่เลือกใน session → ลบต้นฉบับ → commit ที่เลือกพร้อม audit ใน transaction
- `app/views/executive_import.php`: เลือกชีต/แถวหัวตาราง จับคู่คอลัมน์/หน่วยงาน ตัวอย่างก่อน–หลัง เลขบัตรปิดบัง ไม่สร้างหน่วยงานอ้างอิงโดยอัตโนมัติ
- state ผูก actor/อายุ 30 นาที/สุ่ม batch token แยกจาก CSRF; commit ตรวจ id + revision และ unique national_id อีกครั้ง ป้องกันเปลี่ยนข้อมูลระหว่าง preview กับ commit
- `database/upgrade_executives_phase3.sql`: เพิ่ม `executive_education_history` แบบ one-to-many และย้าย `education_text` เดิมเป็นหนึ่งรายการ ไม่เดาแยกบรรทัด การติดตั้งใหม่รวมใน install.sql แล้ว
- คอลัมน์ `executives.education_text` คงโครงสร้างไว้เพื่อความเข้ากันได้ ฟอร์มบุคคลและ Excel ไม่เขียนข้อมูลใหม่ แสดง fallback ก่อน upgrade; SQL ย้ายข้อความครบเป็นหนึ่งรายการแล้วล้างสำเนาเก่าเมื่อยืนยันว่าตรงกัน เพื่อไม่ให้ข้อความที่แก้/ลบแล้วซ่อนค้างในตารางบุคคล
- การศึกษาแต่ละรายการยาวไม่เกิน 6,000 ตัวอักษร ใช้ executive_id + entry_id ตรวจคู่ ล็อกบุคคลและตรวจ revision เช่นเดียวกับ career ลบลูกก่อนแม่เมื่อ Super Admin ลบบุคคล Audit ไม่คัดลอกข้อความการศึกษา
- รายการการศึกษาเรียงตาม id (ลำดับบันทึก) ไม่มีการเดาปีจบจากข้อความ; หากเพิ่ม reports ในอนาคตให้อ่านตารางลูกนี้ ไม่ใช้ education_text
- ทดสอบนอก project ด้วยฐานข้อมูลชั่วคราวและข้อมูลจำลอง ครอบคลุม migration/CRUD/สิทธิ์/rollback/revision/reader/preview/commit/expiry และ responsive views ไม่เก็บไฟล์ทดสอบในชุด deploy

# โมดูลผู้บริหาร ระยะ 4

- `database/upgrade_executives_phase4.sql`: เพิ่ม note แบบ nullable ในประวัติการศึกษา/ดำรงตำแหน่ง, ตาราง executive_photos และ executive_leave_links ไม่มีการแก้ users/ข้อมูลทะเบียนลาเดิม ติดตั้งใหม่รวมใน install.sql
- `app/executive_media.php` โหลดจาก executives.php: ตรวจ schema, หมายเหตุไม่บังคับ 2,000 ตัวอักษร, GD resize/re-encode, upload/delete/response รูป, เชื่อม/ยกเลิก/เลือกรายงาน
- `app/views/executive_media.php`: การ์ดรูปและตารางแฟ้มที่เชื่อมในรายบุคคล หน้าค้นแฟ้มไม่เกิน 50 รายการพร้อมตรวจบุคคลด้วยตนเอง
- รูปตรวจ upload จริง, ขนาดไฟล์, MIME จริง, getimagesize, decoder; ปฏิเสธ SVG/GIF/ไฟล์เสีย จำกัด 8,000 px ต่อด้าน / 16 ล้าน px รวม / 5 MB ปรับ EXIF orientation เมื่อเปิด EXIF และ re-encode JPEG หลัง resize (ไม่มี metadata เดิม)
- รองรับ GD ผ่าน extension ของ PHP ไม่ใช้ Composer/Node/WebGL เป็น runtime เก็บ BLOB JPEG ≤100 KB ใน DB เพื่อรวม backup และเลี่ยงไฟล์ orphan หลัง transaction ล้มเหลว เปลี่ยนรูปเก็บเพียงรูปปัจจุบัน
- หน้า executive_photo ผ่าน Login/role/must_change_password ใน index.php ก่อนส่ง JPEG พร้อม no-store/private/nosniff ไม่มีไฟล์ public และไม่ใส่ภาพหรือชื่อไฟล์ต้นฉบับใน audit
- ทุกการแก้รูป/ประวัติ/ลิงก์ล็อกบุคคลและตรวจ revision ก่อน พร้อม audit ใน transaction; การเชื่อมตรวจ revision แฟ้มต้นทางและ unique case_id ป้องกันเชื่อมผิดซ้ำ/แข่งกัน
- include_in_report เลือกตามแฟ้ม ไม่แก้ข้อมูลต้นทาง; executive_linked_cases(id,true) เป็นจุดอ่านรายการที่เลือกสำหรับรายงานระยะถัดไป รายงานจะใช้ข้อมูลทะเบียนล่าสุด ไม่ใช่ snapshot
- FK case_id ON DELETE CASCADE ทำให้ flow ลบแฟ้มลาเดิมยังทำงาน ลบบุคคลลบรูป/ลิงก์/ประวัติลูกก่อนโดยไม่ลบแฟ้มลา; ลบหรือยกเลิกเชื่อมจำกัด Super Admin
- หากยังไม่ upgrade SQL ระบบเดิมยังอ่านได้ หมายเหตุว่างยังบันทึกประวัติได้ แต่กรอกหมายเหตุ/ใช้รูปหรือลิงก์จะต้อง upgrade ก่อน ไม่มีการเปลี่ยนฐานข้อมูลอัตโนมัติ
- งานรายงานและกรอบตำแหน่งต่อในระยะ 5/6 ด้านล่าง

# โมดูลผู้บริหาร ระยะ 5

- `database/upgrade_executives_phase5.sql`: เพิ่ม executive_position_groups และ executive_positions แยกจากบุคคล รองรับหมวด/ลำดับ/ปิดใช้งาน/กรอบว่าง/วันที่ว่าง/ผู้ดำรง/ผู้รักษาการ และข้อความตำแหน่งรายงาน custom; ไม่อ่านรายชื่อหรือจำนวนกรอบจากภาพมา seed จริง
- `app/executive_positions.php`: ตรวจ input/role/revision, CRUD ใน transaction พร้อม audit, FK ไม่ cascade บุคคล ป้องกันลบหมวดที่มีกรอบ ป้องกันเลือกบุคคลที่ปิดแล้วเป็นคนใหม่ (คงค่าเดิมได้) และกันผู้ดำรงกับรักษาการคนเดียวกัน
- `app/views/executive_positions.php`: รายการหมวด/กรอบ ฟอร์มหมวด/กรอบ และตัวอย่างรายงาน เชื่อมจากหน้าผู้บริหารโดยไม่เพิ่มเมนูข้างใหม่
- `app/executive_reports.php`: แหล่งคอลัมน์/ข้อความรายงานร่วมกันทั้ง HTML/PDF/DOCX รูปแบบ deputy 5 คอลัมน์, legal 6, internal 3 หัวตารางรวมสองชั้น, expert 6; แสดงข้อมูลปัจจุบันเท่านั้น
- PDF ใช้ mPDF 8.3.1 พร้อม dependency จาก composer.lock และ Sarabun derivative DDC Report (OFL) ที่เพิ่ม blank U+200B เพื่อรองรับจุดตัดคำไทยของ mPDF ไม่แก้รูปร่างอักษรและแยกชื่อ/แคชจากต้นฉบับ รายละเอียดและสคริปต์สร้างฟอนต์อยู่ app/report-fonts
- แพ็กเกจ mPDF เก็บ source/license ครบ แต่ไม่แนบ ttfonts ที่ไม่ใช้ประมาณ 87 MB ให้ใช้ app/report-fonts แทน จึงเหลือ vendor ประมาณ 5.5 MB; Composer ใช้ระหว่างพัฒนาเท่านั้น การติดตั้ง dependency ใหม่อาจนำฟอนต์ชุดใหญ่กลับมา ต้องตรวจขนาดก่อน deploy
- Word เป็น OOXML ZIP สร้างด้วย PHP ZipArchive มี styles/table grid/fixed cell widths/repeating headers/cantSplit/keepNext/page footer/A4 orientation ไม่ใช่ HTML เปลี่ยนนามสกุล อ่านได้ด้วย Word จริง
- ส่งออกผ่าน index.php หลังตรวจ login/role/must_change_password; อ่านข้อมูลใน transaction, จำกัด 50 หมวด/500 กรอบ, escape HTML/XML ทุกข้อความ, ไม่ใส่ national_id และไม่ดึง remote URL ใด ๆ จากข้อมูลผู้ใช้
- ไฟล์ที่ส่งออกมี no-store/private และชื่อ ASCII คงรูปแบบ ตรวจ format/วันที่/หมวด/แนวกระดาษจาก whitelist Audit เฉพาะ IDs/count/format ไม่คัดลอกเนื้อหาทั้งรายงาน
- `app/vendor` ถูกบล็อกด้วยกฎ app ของ .htaccess; composer.json/lock ถูกบล็อกด้วยนามสกุลด้วย แคชและไฟล์ชั่วคราวอยู่ storage ที่บล็อกเว็บ และลบไฟล์ Word ใน finally
- ทดสอบ SQL/สิทธิ์/stale revision/ว่างและรักษาการ/ปิดใช้งาน/การลบและ rollback ใน DB แยก, ทดสอบ responsive views และเปิด .docx ด้วย Microsoft Word เพื่อ export เป็น PDF ตรวจภาพรายหน้า (เครื่องนี้ไม่มี LibreOffice สำหรับ render_docx.py)
- รายงานรายบุคคลและ snapshot ต่อในระยะ 6 ด้านล่าง

# โมดูลผู้บริหาร ระยะ 6

- SQL เพิ่ม executives.report_sequence และ executive_report_versions (JSON whitelist + photo BLOB + hash/source revision/creator/as_of/version number) รวม fresh install v9 แล้ว ไม่มี auto migration
- app/executive_personal_reports.php: POST preview เก็บเฉพาะตัวเลือก/IDs ใน session ผูก actor/id และหมดอายุ 30 นาที แล้ว redirect GET URL สั้น รองรับ IIS โดยไม่ส่งรายการประวัติจำนวนมากใน query string
- การบันทึกตรวจ role/CSRF ผ่าน index, ล็อก parent และ revision, rebuild ข้อมูลปัจจุบันแล้วเทียบ preview_hash ป้องกันประวัติ/แฟ้มต้นทางเปลี่ยนหลังดูตัวอย่าง; counter + snapshot + audit เป็น transaction เดียว unique content hash ป้องกันบันทึกซ้ำ
- report_sequence เป็นลำดับเอกสาร ไม่เปลี่ยน personal revision/updated_at และไม่ย้อนเลขหลังลบฉบับ
- ระบุ selection=1 แยก initial/default จาก explicit empty; จำกัดรวม 500 ประวัติ และ JSON 512,000 bytes ตรวจ IDs เป็นของบุคคลนี้ ไม่รับข้อมูลรายงาน/รูปจาก hidden fields ของ client
- snapshot ไม่เก็บ national_id หรือข้อมูลผู้ติดต่อ เก็บรูป JPEG ที่ผ่าน phase4 แล้วไม่เกิน 100 KB ตรวจ hash JSON/ภาพก่อนอ่าน ส่งออกเฉพาะฉบับที่บันทึก ไม่มี remote resource
- app/executive_personal_render.php: HTML/PDF/DOCX ใช้ข้อมูลชุดเดียวกัน หมายเหตุหลายการศึกษา/ตำแหน่ง ประวัติลาแสดงทุกช่วงแยกกัน custom title, A4 portrait/landscape, รูปคงสัดส่วน หัวตารางซ้ำในเอกสารยาว
- app/executive_reports.php แยก PDF document และ DOCX package ให้รายงานรวม/รายบุคคลใช้ร่วมกัน DOCX embed รูป JPEG ภายใน package ไม่อ้าง public URL; วันที่ในคอลัมน์แคบใช้ style SmallDate เพื่อไม่ตัดปี
- Preview บนเว็บใช้ HTML image size/column width attributes และ CSS ภายนอกเพื่อทำงานภายใต้ CSP ที่ไม่อนุญาต inline style; mPDF ใช้ inline dimension หน่วย mm เฉพาะเอกสาร
- ทุกบทบาทดู saved versions; draft/save/export เฉพาะ admin/superAdmin; delete version เฉพาะ superAdmin + confirmation + scoped executive/version + parent revision; whole-person delete ลบ versions ใน transaction เดิม แต่ไม่ลบ leave cases
- Audit เก็บ metadata/version/hash/format ไม่คัดลอกเนื้อหา JSON/photo ลง audit; export private/no-store, format whitelist และ attachment ASCII พร้อม length
- ทดสอบ fresh/upgrade ใน DB แยก, immutable snapshot, photo, role/invalid/cross-person/stale/idempotency/rollback/delete/counter, native OOXML; browser views และ mobile/confirm; HTTP PDF/DOCX headers/สิทธิ์ และ regression phase5 ตรวจ PDF/Word ด้วยภาพทุกหน้าโดยใช้ข้อมูลจำลอง ไม่แก้ installed DB
