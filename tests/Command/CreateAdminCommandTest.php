<?php

namespace App\Tests\Command;

use App\Entity\User;
use App\Story\UsersStory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class CreateAdminCommandTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;

    public function setUp(): void
    {
        self::bootKernel();
    }

    public function testCreateNewAdmin(): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:create-admin'));

        $tester->execute([
            'email' => 'new-admin@example.com',
            'password' => 'SuperSecret123',
        ]);

        $tester->assertCommandIsSuccessful();

        // Проверяем через репозиторий/EM, что пользователь появился в БД с ролью ROLE_ADMIN
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'new-admin@example.com']);

        $this->assertNotNull($user);
        $this->assertContains('ROLE_ADMIN', $user->getRoles());

        // Проверяем, что пароль действительно захеширован и валиден
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($user, 'SuperSecret123'));
    }

    public function testRestrictedPromoteExistingAdminWithoutForceOption(): void
    {
        UsersStory::load();

        $user = UsersStory::getAdmin();

        $this->_testPromoteExistingUser($user, false, expectedCommandIsSuccessful: false);
    }

    public function testPromoteExistingUserToAdminWithForceOption(): void
    {
        UsersStory::load();

        $user = UsersStory::getRandomUser();
        $this->_testPromoteExistingUser($user);
    }

    public function testPromoteExistingAdmiWithForceOption(): void
    {
        UsersStory::load();

        $user = UsersStory::getAdmin();

        $this->_testPromoteExistingUser($user);
    }



    private function _testPromoteExistingUser(User $existingUser, bool $forceOption = true, bool $expectedCommandIsSuccessful = true): ?User
    {
        $newPassword = $existingUser->getPassword() . '!@NewAdminPass456!@';

        $tester = new CommandTester((new Application(self::$kernel))->find('app:create-admin'));

        // Запускаем команду для существующего email с новым паролем
        $tester->execute([
            'email' => $existingUser->getEmail(),
            'password' => $newPassword,
            '--force' => $forceOption,
        ]);
        if ($expectedCommandIsSuccessful) {
            $tester->assertCommandIsSuccessful();
        } else {
            $this->assertSame(Command::FAILURE, $tester->getStatusCode());
            return null;
        }


        // Очищаем кэш Doctrine, чтобы гарантированно прочитать свежие данные из БД
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $updatedUser = $em->getRepository(User::class)->findOneBy(['email' => $existingUser->getEmail()]);
        $this->assertNotNull($updatedUser);
        $this->assertContains(User::ROLE_ADMIN, $updatedUser->getRoles());

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($updatedUser, $newPassword));

        return $updatedUser;
    }

    public function testChangeLocaleWhenExistsUser(): void
    {
        // locale list can be changed 
        $locales = ['en', 'ru'];

        UsersStory::load();
        $user = UsersStory::getRandomUser();

        $tester = new CommandTester((new Application(self::$kernel))->find('app:create-admin'));
        $content = [];
        $contentHash = [];
        $duplicates = [];
        foreach ($locales as $locale) {

            $tester->execute([
                'email' => $user->getEmail(),
                'password' => $user->getPassword() . 'SuperSecret123',
                '--force' => true,
                '--locale' => $locale,
            ]);

            $tester->assertCommandIsSuccessful();
            $output = $tester->getDisplay();

            $hash = sha1($output);
            $found = array_search($hash, $contentHash, 'true');
            if (false !== $found) {
                // output duplicate found!
                $duplicates[$locales[$found]][] = $locale;
            }
            $contentHash[] = $hash;

            //$content[$locale] = $output;
        };

        $this->assertTrue(0 == count($duplicates), 'All outputs should differ based on the locale but now ' .
            join(
                '; ',
                array_map(
                    static fn(string $k, array $v): string => "$k=" . join('=', $v),
                    array_keys($duplicates),
                    array_values($duplicates)
                )
            ));
    }

    private function getUser(): User
    {
        return UserFactory::new(
            [
                'email' => 'test@example.com',
                'password' => 'some',
            ]
        )
            ->withoutPersisting()
            ->create();
    }
}
