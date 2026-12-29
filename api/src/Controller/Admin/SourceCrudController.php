<?php

namespace App\Controller\Admin;

use App\Entity\Source;
use App\Service\SourceCatalog;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends AbstractCrudController<Source>
 */
class SourceCrudController extends AbstractCrudController
{
    public function __construct(private readonly SourceCatalog $catalog)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Source::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Source')
            ->setEntityLabelInPlural('Sources')
            ->setDefaultSort(['url' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('url', 'URL');
        yield BooleanField::new('isVisible', 'Visible');
        yield AssociationField::new('controversyItems', 'Faits')->autocomplete();
        yield AssociationField::new('campaignPromises', 'Promesses')->autocomplete();
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance instanceof Source) {
            $reused = $this->catalog->reusePosted($entityInstance);
            if ($reused !== $entityInstance) {
                parent::updateEntity($entityManager, $reused);

                return;
            }
        }

        parent::persistEntity($entityManager, $entityInstance);
    }
}
