<?php

declare(strict_types=1);

namespace MageSuite\BrandManagement\Test\Integration\Controller\Adminhtml\Brand;

#[\Magento\TestFramework\Fixture\AppArea('adminhtml')]
class UploadTest extends \Magento\TestFramework\TestCase\AbstractBackendController
{
    protected const TMP_FILES_DIRECTORY = __DIR__ . '/../../../_files/tmp/';

    protected ?\Magento\Framework\Filesystem\Directory\ReadInterface $mediaDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mediaDirectory = $this->_objectManager->get(\Magento\Framework\Filesystem::class)->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA);
    }

    #[\Magento\TestFramework\Fixture\DbIsolation(false)]
    #[\Magento\TestFramework\Fixture\DataFixture('MageSuite_BrandManagement::Test/Integration/_files/brand_image.php')]
    public function testUploadActionWithCorrectData(): void
    {
        $response = $this->dispatchUpload('magento_image.jpg', self::TMP_FILES_DIRECTORY . 'magento_image.jpg');

        $this->assertArrayHasKey('name', $response);
        $this->assertFalse($response['error']);
        $this->assertTrue($this->mediaDirectory->isFile(sprintf('%s/%s', \MageSuite\BrandManagement\Controller\Adminhtml\Brand\NewImage::BRANDS_MEDIA_PATH, $response['name'])));
    }

    #[\Magento\TestFramework\Fixture\DbIsolation(false)]
    #[\Magento\TestFramework\Fixture\DataFixture('MageSuite_BrandManagement::Test/Integration/_files/brand_image.php')]
    public function testUploadActionWithWrongData(): void
    {
        $response = $this->dispatchUpload('magento_image.jpg', self::TMP_FILES_DIRECTORY . 'missing_magento_image.jpg');

        $this->assertFalse($response['success']);
        $this->assertNotEmpty($response['error']);
    }

    #[\Magento\TestFramework\Fixture\DbIsolation(false)]
    #[\Magento\TestFramework\Fixture\DataFixture('MageSuite_BrandManagement::Test/Integration/_files/brand_image.php')]
    public function testUploadActionRejectsFileWithExtensionOutsideAllowedList(): void
    {
        $response = $this->dispatchUpload('magento_image.pdf', self::TMP_FILES_DIRECTORY . 'magento_image.jpg');

        $this->assertFalse($response['success']);
        $this->assertFalse($this->mediaDirectory->isExist(sprintf('%s/magento_image.pdf', \MageSuite\BrandManagement\Controller\Adminhtml\Brand\NewImage::BRANDS_MEDIA_PATH)));
    }

    protected function dispatchUpload(string $fileName, string $tmpName): array
    {
        $_FILES = [
            'brand_icon' => [
                'name' => $fileName,
                'type' => 'image/jpg',
                'tmp_name' => $tmpName,
                'error' => 0,
                'size' => 13864,
            ],
        ];

        $this->getRequest()->setPostValue(['param_name' => 'brand_icon']);
        $this->dispatch('backend/brands/brand/newImage');

        return $this->_objectManager->get(\Magento\Framework\Serialize\SerializerInterface::class)->unserialize($this->getResponse()->getBody());
    }
}
