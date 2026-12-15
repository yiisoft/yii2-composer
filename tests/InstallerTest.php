<?php

namespace tests;

use Composer\Composer;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\OperationInterface;
use Composer\DependencyResolver\Operation\UninstallOperation;
use Composer\Installer\LibraryInstaller;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\NullIO;
use Composer\Package\Package;
use Composer\Repository\InstalledArrayRepository;
use Composer\Util\Filesystem;
use yii\composer\Installer;
use yii\composer\Plugin;

class InstallerTest extends TestCase
{
    private const BASE_YII_FILES = ['Yii.php', 'BaseYii.php', 'classes.php'];

    /**
     * @var string
     */
    private $vendorDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vendorDir = sys_get_temp_dir() . '/yii2-composer-' . uniqid('', true);
        mkdir($this->vendorDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->removeDirectory($this->vendorDir);
        parent::tearDown();
    }

    public function testRemoveBaseYiiFilesRemovesLinks(): void
    {
        $installer = $this->getInstaller();
        $this->invokeMethod($installer, 'linkBaseYiiFiles');

        $this->invokeMethod($installer, 'removeBaseYiiFiles');

        $this->assertDirectoryDoesNotExist($this->vendorDir . '/yiisoft/yii2');
    }

    /**
     * Composer 2 runs the uninstall of yiisoft/yii2-dev and the install of yiisoft/yii2 in one batch in parallel:
     * the framework files may already be in vendor/yiisoft/yii2 when the links are removed.
     */
    public function testRemoveBaseYiiFilesKeepsFrameworkFiles(): void
    {
        $yiiDir = $this->vendorDir . '/yiisoft/yii2';
        mkdir($yiiDir, 0777, true);
        foreach (self::BASE_YII_FILES as $file) {
            file_put_contents($yiiDir . '/' . $file, "<?php\n\n// framework $file\n");
        }

        $this->invokeMethod($this->getInstaller(), 'removeBaseYiiFiles');

        foreach (self::BASE_YII_FILES as $file) {
            $this->assertStringEqualsFile($yiiDir . '/' . $file, "<?php\n\n// framework $file\n");
        }
    }

    public function testRemoveBaseYiiFilesWithoutYii2Directory(): void
    {
        $this->invokeMethod($this->getInstaller(), 'removeBaseYiiFiles');

        $this->assertDirectoryDoesNotExist($this->vendorDir . '/yiisoft/yii2');
    }

    /**
     * Composer 2 uninstalls yiisoft/yii2 in parallel with installing yiisoft/yii2-dev in the same batch:
     * removing the yiisoft/yii2 directory may delete the links already written by the yii2-dev install.
     */
    public function testUninstallOfYii2RestoresLinksOfYii2Dev(): void
    {
        $this->dispatchPostPackageUninstall(
            new UninstallOperation(new Package('yiisoft/yii2', '2.0.55.0', '2.0.55')),
            [new Package('yiisoft/yii2-dev', 'dev-main', 'dev-main')]
        );

        foreach (self::BASE_YII_FILES as $file) {
            $this->assertStringContainsString(
                "/../yii2-dev/framework/$file'",
                (string)file_get_contents($this->vendorDir . '/yiisoft/yii2/' . $file)
            );
        }
    }

    public function testUninstallOfYii2WithoutYii2DevWritesNoLinks(): void
    {
        $this->dispatchPostPackageUninstall(
            new UninstallOperation(new Package('yiisoft/yii2', '2.0.55.0', '2.0.55')),
            []
        );

        $this->assertDirectoryDoesNotExist($this->vendorDir . '/yiisoft/yii2');
    }

    public function testUninstallOfOtherPackageWritesNoLinks(): void
    {
        $this->dispatchPostPackageUninstall(
            new UninstallOperation(new Package('yiisoft/yii2-redis', '2.0.20.0', '2.0.20')),
            [new Package('yiisoft/yii2-dev', 'dev-main', 'dev-main')]
        );

        $this->assertDirectoryDoesNotExist($this->vendorDir . '/yiisoft/yii2');
    }

    public function testInstallOfYii2WritesNoLinks(): void
    {
        $this->dispatchPostPackageUninstall(
            new InstallOperation(new Package('yiisoft/yii2', '2.0.55.0', '2.0.55')),
            [new Package('yiisoft/yii2-dev', 'dev-main', 'dev-main')]
        );

        $this->assertDirectoryDoesNotExist($this->vendorDir . '/yiisoft/yii2');
    }

    /**
     * @param Package[] $installed packages of the local repository after the batch
     */
    private function dispatchPostPackageUninstall(OperationInterface $operation, array $installed): void
    {
        $plugin = new Plugin();
        $property = new \ReflectionProperty(Plugin::class, '_installer');
        $property->setAccessible(true);
        $property->setValue($plugin, $this->getInstaller());
        $event = new PackageEvent(
            PackageEvents::POST_PACKAGE_UNINSTALL,
            new Composer(),
            new NullIO(),
            false,
            new InstalledArrayRepository($installed),
            [$operation],
            $operation
        );

        $subscribed = Plugin::getSubscribedEvents();
        $this->assertArrayHasKey(PackageEvents::POST_PACKAGE_UNINSTALL, $subscribed);
        $plugin->{$subscribed[PackageEvents::POST_PACKAGE_UNINSTALL]}($event);
    }

    private function getInstaller(): Installer
    {
        $installer = (new \ReflectionClass(Installer::class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty(LibraryInstaller::class, 'vendorDir');
        $property->setAccessible(true);
        $property->setValue($installer, $this->vendorDir);

        return $installer;
    }
}
