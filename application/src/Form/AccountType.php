<?php

/*
 * This file is part of the 3D Follow project.
 * (c) Loïck Piera <pyrech@gmail.com>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Form;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * @extends AbstractType<User>
 */
class AccountType extends AbstractType
{
    /**
     * @param array<string, string> $localeLabels
     */
    public function __construct(
        private readonly array $localeLabels,
        private readonly UserRepository $userRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $user */
        $user = $options['user'];

        $builder
            ->add('username', null, [
                'label' => 'account.index.form.username.label',
                'constraints' => [
                    new NotBlank(message: 'validation.username_required'),
                    // Length of the User::$username column
                    new Length(max: 180),
                    // The form is not bound to the User, so its UniqueEntity constraint is not checked
                    new Callback(function (?string $username, ExecutionContextInterface $context) use ($user): void {
                        $existingUser = $this->userRepository->findOneBy(['username' => $username]);

                        if ($existingUser && $existingUser !== $user) {
                            $context->addViolation('validation.username_existing');
                        }
                    }),
                ],
            ])
            ->add('isPrinter', ChoiceType::class, [
                'label' => 'account.index.form.isPrinter.label',
                'required' => true,
                'choices' => [
                    'common.yes' => true,
                    'common.no' => false,
                ],
                'expanded' => true,
            ])
            ->add('defaultLocale', ChoiceType::class, [
                'label' => 'account.index.form.defaultLocale.label',
                'required' => false,
                'choices' => array_flip($this->localeLabels),
            ])
            ->add('oldPassword', PasswordType::class, [
                'label' => 'account.index.form.oldPassword.label',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new NotBlank(
                        message: 'validation.old_password_required',
                        groups: ['password_change'],
                    ),
                ],
            ])
            ->add('newPassword', PasswordType::class, [
                'label' => 'account.index.form.newPassword.label',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new NotBlank(
                        groups: ['password_change'],
                    ),
                    new Length(
                        min: 6,
                        minMessage: 'validation.password_length',
                        // max length allowed by Symfony for security reasons
                        max: 4096,
                        groups: ['password_change'],
                    ),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('validation_groups', static function (FormInterface $form) {
            $groups = ['Default'];

            if ($form->get('oldPassword')->getData() || $form->get('newPassword')->getData()) {
                $groups[] = 'password_change';
            }

            return $groups;
        });
        $resolver->setRequired('user');
        $resolver->setAllowedTypes('user', User::class);
    }
}
