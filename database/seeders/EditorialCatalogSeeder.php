<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Section;
use Illuminate\Database\Seeder;

class EditorialCatalogSeeder extends Seeder
{
    private const SECTIONS = [
        ['slug' => 'national', 'label' => ['fr' => 'Actualités nationales', 'ar' => 'أخبار وطنية', 'en' => 'National news'], 'categories' => [
            ['slug' => 'institutions-nationales', 'fr' => 'Institutions', 'ar' => 'المؤسسات', 'en' => 'Institutions'],
            ['slug' => 'regions-nationales', 'fr' => 'Régions', 'ar' => 'المناطق', 'en' => 'Regions'],
        ]],
        ['slug' => 'international', 'label' => ['fr' => 'Actualités internationales', 'ar' => 'أخبار دولية', 'en' => 'International news'], 'categories' => [
            ['slug' => 'afrique', 'fr' => 'Afrique', 'ar' => 'أفريقيا', 'en' => 'Africa'],
            ['slug' => 'monde', 'fr' => 'Monde', 'ar' => 'العالم', 'en' => 'World'],
        ]],
        ['slug' => 'monde-arabe', 'label' => ['fr' => 'Monde arabe', 'ar' => 'العالم العربي', 'en' => 'Arab world'], 'categories' => [
            ['slug' => 'maghreb', 'fr' => 'Maghreb', 'ar' => 'المغرب العربي', 'en' => 'Maghreb'],
            ['slug' => 'machrek', 'fr' => 'Machrek', 'ar' => 'المشرق', 'en' => 'Mashreq'],
        ]],
        ['slug' => 'politique', 'label' => ['fr' => 'Politique', 'ar' => 'سياسة', 'en' => 'Politics'], 'categories' => [
            ['slug' => 'gouvernement', 'fr' => 'Gouvernement', 'ar' => 'الحكومة', 'en' => 'Government'],
            ['slug' => 'elections', 'fr' => 'Élections', 'ar' => 'الانتخابات', 'en' => 'Elections'],
        ]],
        ['slug' => 'economie', 'label' => ['fr' => 'Économie', 'ar' => 'اقتصاد', 'en' => 'Economy'], 'categories' => [
            ['slug' => 'entreprises', 'fr' => 'Entreprises', 'ar' => 'المؤسسات', 'en' => 'Business'],
            ['slug' => 'marches', 'fr' => 'Marchés', 'ar' => 'الأسواق', 'en' => 'Markets'],
        ]],
        ['slug' => 'sport', 'label' => ['fr' => 'Sport', 'ar' => 'رياضة', 'en' => 'Sports'], 'categories' => [
            ['slug' => 'football', 'fr' => 'Football', 'ar' => 'كرة القدم', 'en' => 'Football'],
            ['slug' => 'autres-sports', 'fr' => 'Autres sports', 'ar' => 'رياضات أخرى', 'en' => 'Other sports'],
        ]],
        ['slug' => 'culture', 'label' => ['fr' => 'Culture', 'ar' => 'ثقافة', 'en' => 'Culture'], 'categories' => [
            ['slug' => 'livres', 'fr' => 'Livres', 'ar' => 'كتب', 'en' => 'Books'],
            ['slug' => 'arts', 'fr' => 'Arts', 'ar' => 'فنون', 'en' => 'Arts'],
        ]],
        ['slug' => 'technologie', 'label' => ['fr' => 'Technologie', 'ar' => 'تكنولوجيا', 'en' => 'Technology'], 'categories' => [
            ['slug' => 'numerique', 'fr' => 'Numérique', 'ar' => 'الرقمي', 'en' => 'Digital'],
            ['slug' => 'innovation', 'fr' => 'Innovation', 'ar' => 'ابتكار', 'en' => 'Innovation'],
        ]],
        ['slug' => 'sante', 'label' => ['fr' => 'Santé', 'ar' => 'صحة', 'en' => 'Health'], 'categories' => [
            ['slug' => 'medecine', 'fr' => 'Médecine', 'ar' => 'الطب', 'en' => 'Medicine'],
            ['slug' => 'sante-publique', 'fr' => 'Santé publique', 'ar' => 'الصحة العامة', 'en' => 'Public health'],
        ]],
        ['slug' => 'societe', 'label' => ['fr' => 'Société', 'ar' => 'مجتمع', 'en' => 'Society'], 'categories' => [
            ['slug' => 'education', 'fr' => 'Éducation', 'ar' => 'التعليم', 'en' => 'Education'],
            ['slug' => 'environnement', 'fr' => 'Environnement', 'ar' => 'البيئة', 'en' => 'Environment'],
        ]],
        ['slug' => 'multimedia', 'label' => ['fr' => 'Multimédia', 'ar' => 'وسائط متعددة', 'en' => 'Multimedia'], 'categories' => [
            ['slug' => 'video', 'fr' => 'Vidéos', 'ar' => 'فيديو', 'en' => 'Video'],
            ['slug' => 'photoreportage', 'fr' => 'Photoreportages', 'ar' => 'تقارير مصورة', 'en' => 'Photo reports'],
        ]],
        ['slug' => 'direct', 'label' => ['fr' => 'Direct', 'ar' => 'مباشر', 'en' => 'Live'], 'categories' => [
            ['slug' => 'direct-evenements', 'fr' => 'Événements', 'ar' => 'الأحداث', 'en' => 'Events'],
            ['slug' => 'direct-conferences', 'fr' => 'Conférences de presse', 'ar' => 'المؤتمرات الصحفية', 'en' => 'Press conferences'],
        ]],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::SECTIONS as $sortOrder => $definition) {
            $section = Section::query()->firstOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['label'],
                    'is_active' => true,
                    'sort_order' => $sortOrder + 1,
                ],
            );

            foreach ($definition['categories'] as $category) {
                Category::query()->firstOrCreate(
                    ['slug' => $category['slug']],
                    [
                        'section_id' => $section->id,
                        'name' => ['fr' => $category['fr'], 'ar' => $category['ar'], 'en' => $category['en']],
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
