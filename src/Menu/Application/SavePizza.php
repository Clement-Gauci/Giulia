<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaNotFound;
use App\Menu\Domain\PizzaRejected;
use App\Menu\Domain\PizzaStoreInterface;
use App\Shared\Domain\Clock;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Crée ou modifie une pizza de la carte.
 *
 * Le slug (adresse de la fiche, dans le sitemap) est fixé à la création et ne
 * suit jamais un changement de nom. Une seule pizza signature : la désigner
 * la retire aux autres. 80 pizzas au plus (budget disque des photos).
 */
final readonly class SavePizza
{
    public const MAX_PIZZAS = 80;

    public function __construct(
        private PizzaStoreInterface $pizzas,
        private Clock $clock,
    ) {}

    /** @throws PizzaRejected */
    public function __invoke(PizzaInput $input, EmailAddress $by): int
    {
        $details = new PizzaDetails(
            $input->sectionId, $input->name, $input->priceCents, $input->ingredients,
            $input->tags, $input->allergens, $input->signature, $input->diameterCm,
        );
        $sections = array_map(static fn ($s) => $s->id, $this->pizzas->sections());
        if (!in_array($details->sectionId, $sections, true)) {
            throw new PizzaRejected('Cette section de la carte n’existe plus.');
        }
        $now = $this->clock->now();

        if ($input->id === null) {
            if (count($this->pizzas->pizzas()) >= self::MAX_PIZZAS) {
                throw new PizzaRejected(sprintf('%d pizzas au maximum sur la carte : supprimez-en une avant d’en ajouter une autre.', self::MAX_PIZZAS));
            }
            $id = $this->pizzas->create($this->uniqueSlug($details->name), $details, $now, $by->value);
        } else {
            if ($this->pizzas->find($input->id) === null) {
                throw new PizzaNotFound();
            }
            $id = $input->id;
            $this->pizzas->update($id, $details, $now, $by->value);
        }

        if ($details->signature) {
            $this->pizzas->clearSignatureExcept($id, $now, $by->value);
        }

        return $id;
    }

    private function uniqueSlug(string $name): string
    {
        $base = substr(strtolower((string) (new AsciiSlugger('fr'))->slug($name)), 0, 70) ?: 'pizza';
        $slug = $base;
        for ($n = 2; $this->pizzas->slugExists($slug); ++$n) {
            $slug = "$base-$n";
        }

        return $slug;
    }
}
