<?php
namespace App\Menu\Domain;

/** Les 14 allergènes à déclaration obligatoire (règlement INCO n° 1169/2011, annexe II). */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaces';
    case Eggs = 'oeufs';
    case Fish = 'poissons';
    case Peanuts = 'arachides';
    case Soy = 'soja';
    case Milk = 'lait';
    case Nuts = 'fruits-a-coque';
    case Celery = 'celeri';
    case Mustard = 'moutarde';
    case Sesame = 'sesame';
    case Sulphites = 'sulfites';
    case Lupin = 'lupin';
    case Molluscs = 'mollusques';

    /** En minuscules : il s'affiche au fil d'une phrase (« Allergènes : gluten, lait. »). */
    public function label(): string
    {
        return match ($this) {
            self::Gluten => 'gluten',
            self::Crustaceans => 'crustacés',
            self::Eggs => 'œufs',
            self::Fish => 'poissons',
            self::Peanuts => 'arachides',
            self::Soy => 'soja',
            self::Milk => 'lait',
            self::Nuts => 'fruits à coque',
            self::Celery => 'céleri',
            self::Mustard => 'moutarde',
            self::Sesame => 'sésame',
            self::Sulphites => 'sulfites',
            self::Lupin => 'lupin',
            self::Molluscs => 'mollusques',
        };
    }
}
