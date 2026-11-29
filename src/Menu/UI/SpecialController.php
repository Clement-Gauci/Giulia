<?php

namespace App\Menu\UI;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\ChangeSpecialPhoto;
use App\Menu\Application\MonthlySpecialInput;
use App\Menu\Application\SaveMonthlySpecial;
use App\Menu\Domain\SpecialRejected;
use App\Menu\Domain\SpecialSettings;
use App\Menu\Domain\SpecialStoreInterface;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Money;
use App\Shared\Domain\Photo\PhotoRejected;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pizza du moment (CNT-02) : un seul formulaire, envoyé d'un bloc avec la
 * photo éventuelle (fonctionne sans JavaScript). admin.js ajoute la barre
 * d'enregistrement, la liste d'ingrédients éditable, l'aperçu en direct et
 * la réduction de la photo dans le navigateur avant l'envoi.
 */
#[Route('/admin/pizza-du-moment')]
final class SpecialController extends AbstractController
{
    public function __construct(private readonly SpecialStoreInterface $store) {}

    #[Route('', name: 'admin_special', methods: ['GET'])]
    public function edit(): Response
    {
        $s = $this->store->load();

        return $this->page([
            'active' => $s?->active ?? false,
            'name' => $s?->name ?? '',
            'price' => $s === null ? '' : self::price($s->priceCents),
            'period' => $s?->period ?? '',
            'pitch' => $s?->pitch ?? '',
            'ingredients' => $s?->ingredients ?? [],
            'tags' => array_map(static fn (Tag $t) => $t->value, $s?->tags ?? []),
        ]);
    }

    #[Route('', name: 'admin_special_save', methods: ['POST'])]
    public function save(Request $request, SaveMonthlySpecial $save, ChangeSpecialPhoto $changePhoto): Response
    {
        // Envoi plus lourd que post_max_size : PHP vide le formulaire entier.
        if ($request->request->count() === 0 && (int) $request->server->get('CONTENT_LENGTH') > 0) {
            $this->addFlash('toast', 'Photo trop lourde : rien n’a été enregistré. Réessayez avec une photo plus petite.');

            return $this->redirectToRoute('admin_special');
        }
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_special');
        }

        $form = [
            'active' => $request->request->getBoolean('active'),
            'name' => $request->request->getString('name'),
            'price' => trim($request->request->getString('price')),
            'period' => $request->request->getString('period'),
            'pitch' => $request->request->getString('pitch'),
            'ingredients' => array_values(array_filter(array_map('strval', $request->request->all('ingredients')), static fn (string $i) => trim($i) !== '')),
            'tags' => array_values(array_intersect(array_map('strval', $request->request->all('tags')), array_map(static fn (Tag $t) => $t->value, Tag::cases()))),
        ];

        $cents = self::cents($form['price']);
        if ($cents === null) {
            return $this->page($form, ['price' => 'Saisissez un prix, par exemple 16,90.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $by = EmailAddress::fromString($this->getUser()->getUserIdentifier());
        try {
            $save(new MonthlySpecialInput($form['active'], $form['name'], $cents, $form['period'], $form['pitch'], $form['ingredients'], $form['tags']), $by);
        } catch (SpecialRejected $e) {
            return $this->page($form, [self::field($e->getMessage()) => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $message = 'Pizza du moment enregistrée.';
        $file = $request->files->get('photo');
        try {
            if ($file instanceof UploadedFile) {
                if (!$file->isValid()) {
                    throw new PhotoRejected($file->getError() === \UPLOAD_ERR_INI_SIZE || $file->getError() === \UPLOAD_ERR_FORM_SIZE
                        ? 'la photo est trop lourde pour l’hébergement.'
                        : 'l’envoi de la photo a échoué, réessayez.');
                }
                $stored = $changePhoto($file->getPathname(), $by);
                if ($stored?->warning !== null) {
                    $message .= ' ' . $stored->warning;
                }
            } elseif ($request->request->getBoolean('remove_photo')) {
                $changePhoto(null, $by);
            }
        } catch (PhotoRejected $e) {
            $message = 'Pizza du moment enregistrée, mais pas la photo : ' . lcfirst(rtrim($e->getMessage(), '.')) . '.';
        }

        $this->addFlash('toast', $message);

        return $this->redirectToRoute('admin_special');
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors champ → message
     */
    private function page(array $form, array $errors = [], int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/special.html.twig', [
            'form' => $form,
            'errors' => $errors,
            'photo' => $this->store->photo(),
            'tags' => Tag::cases(),
        ], new Response(status: $status));
    }

    /** « 16,90 », « 16.9 », « 16 », « 16,90 € » → 1690 ; null si illisible. */
    public static function cents(string $price): ?int
    {
        $price = str_replace([' ', "\u{a0}", "\u{202f}", '€'], '', $price);
        if (preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?$/', $price, $m) !== 1) {
            return null;
        }
        $cents = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');

        return $cents > 0 ? $cents : null;
    }

    /** 1690 → « 16,90 » (sans le symbole, affiché à côté du champ). */
    public static function price(int $cents): string
    {
        return Money::fromCents($cents)->amount();
    }

    /** Le champ à signaler pour un refus du métier. */
    private static function field(string $message): string
    {
        return match (true) {
            str_contains($message, 'nom') => 'name',
            str_contains($message, 'prix') => 'price',
            str_contains($message, 'accroche') => 'period',
            str_contains($message, 'présentation') => 'pitch',
            str_contains($message, 'ingrédient') => 'ingredients',
            default => 'tags',
        };
    }
}
