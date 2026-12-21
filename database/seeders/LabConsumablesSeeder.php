<?php

namespace Database\Seeders;

use App\Models\Item;
use Illuminate\Database\Seeder;

class LabConsumablesSeeder extends Seeder
{
    /**
     * Seed consumable items used by medical laboratories.
     */
    public function run(): void
    {
        $items = [
            ['name' => 'أنابيب اختبار EDTA أرجواني (EDTA Tube - Purple Top)', 'unit' => 'علبة', 'cost_price' => 45],
            ['name' => 'أنابيب اختبار هيبارين أخضر (Heparin Tube - Green Top)', 'unit' => 'علبة', 'cost_price' => 48],
            ['name' => 'أنابيب اختبار سيترات الصوديوم أزرق (Sodium Citrate Tube - Blue Top)', 'unit' => 'علبة', 'cost_price' => 50],
            ['name' => 'أنابيب جل فصل المصل ذهبي (Serum Separator Tube - Gold Top)', 'unit' => 'علبة', 'cost_price' => 55],
            ['name' => 'أنابيب عادية بدون إضافات أحمر (Plain Tube - Red Top)', 'unit' => 'علبة', 'cost_price' => 40],
            ['name' => 'أنابيب إيبندورف 1.5 مل (Eppendorf Tube 1.5ml)', 'unit' => 'كيس', 'cost_price' => 30],
            ['name' => 'قفازات فحص لاتكس (Latex Examination Gloves)', 'unit' => 'صندوق', 'cost_price' => 60],
            ['name' => 'قفازات نيتريل خالية من البودرة (Powder-Free Nitrile Gloves)', 'unit' => 'صندوق', 'cost_price' => 75],
            ['name' => 'كمامات طبية ثلاث طبقات (3-Ply Medical Face Mask)', 'unit' => 'صندوق', 'cost_price' => 35],
            ['name' => 'محاقن طبية 5 مل (Medical Syringe 5ml)', 'unit' => 'علبة', 'cost_price' => 40],
            ['name' => 'إبر سحب الدم (Blood Collection Needle - Vacutainer)', 'unit' => 'علبة', 'cost_price' => 65],
            ['name' => 'قطن طبي (Medical Cotton)', 'unit' => 'كيس', 'cost_price' => 20],
            ['name' => 'كحول إيثيلي 70% معقم (Ethyl Alcohol 70% Disinfectant)', 'unit' => 'عبوة', 'cost_price' => 25],
            ['name' => 'شرائح ميكروسكوب زجاجية (Glass Microscope Slides)', 'unit' => 'علبة', 'cost_price' => 55],
            ['name' => 'أغطية شرائح ميكروسكوب (Microscope Cover Slips)', 'unit' => 'علبة', 'cost_price' => 30],
            ['name' => 'أطراف ماصة صغيرة (Small Pipette Tips)', 'unit' => 'كيس', 'cost_price' => 35],
            ['name' => 'أطراف ماصة كبيرة (Large Pipette Tips)', 'unit' => 'كيس', 'cost_price' => 40],
            ['name' => 'شرائط قياس السكر - جلوكوميتر (Blood Glucose Test Strips)', 'unit' => 'علبة', 'cost_price' => 90],
            ['name' => 'حاويات عينات بول/براز بلاستيكية (Urine/Stool Sample Container)', 'unit' => 'كيس', 'cost_price' => 25],
            ['name' => 'أكياس عينات بلاستيكية - خطر حيوي (Biohazard Specimen Bag)', 'unit' => 'كيس', 'cost_price' => 20],
            ['name' => 'شاش طبي معقم (Sterile Medical Gauze)', 'unit' => 'علبة', 'cost_price' => 18],
            ['name' => 'لاصق طبي - بلاستر (Medical Adhesive Tape)', 'unit' => 'لفة', 'cost_price' => 12],
            ['name' => 'معقم أيدي كحولي (Alcohol Hand Sanitizer)', 'unit' => 'عبوة', 'cost_price' => 28],
            ['name' => 'رباط ضغط للسحب الوريدي (Tourniquet)', 'unit' => 'قطعة', 'cost_price' => 15],
        ];

        foreach ($items as $itemData) {
            Item::firstOrCreate(['name' => $itemData['name']], $itemData);
        }
    }
}
