<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ProfileType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function home(): Response
    {
        return $this->render('home/index.html.twig');
    }

    #[Route('/about', name: 'app_about')]
    public function about(): Response
    {
        return $this->render('home/about.html.twig');
    }

    #[Route('/contact', name: 'app_contact')]
    public function contact(): Response
    {
        return $this->render('home/contact.html.twig');
    }

    #[Route('/services', name: 'app_services')]
    public function services(): Response
    {
        return $this->render('home/services.html.twig');
    }

    #[Route('/profil', name: 'app_profile')]
    #[IsGranted('ROLE_USER')]
    public function profile(Request $request, EntityManagerInterface $entityManager, SluggerInterface $slugger): Response
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(ProfileType::class, $user, [
            'attr' => ['novalidate' => 'novalidate'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $profileImage */
            $profileImage = $form->get('profileImage')->getData();

            if ($profileImage instanceof UploadedFile) {
                $uploadDir = (string) $this->getParameter('profile_upload_dir');

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }

                $originalFilename = pathinfo($profileImage->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename)->lower();
                $newFilename = sprintf('%s-%s.%s', $safeFilename, uniqid('', true), $profileImage->guessExtension() ?: 'bin');
                $previousImage = $user->getProfileImageName();

                $profileImage->move($uploadDir, $newFilename);
                $user->setProfileImageName($newFilename);

                if ($previousImage) {
                    $previousPath = $uploadDir . DIRECTORY_SEPARATOR . $previousImage;

                    if (is_file($previousPath)) {
                        unlink($previousPath);
                    }
                }
            }

            $entityManager->flush();
            $this->addFlash('success', 'Profil mis a jour avec succes.');

            return $this->redirectToRoute('app_profile');
        }

        return $this->render('utilisateurs/profil.html.twig', [
            'profileForm' => $form,
            'profileImagePath' => $user->getProfileImageName()
                ? 'uploads/profiles/' . $user->getProfileImageName()
                : 'img/profile.webp',
        ]);
    }
}
