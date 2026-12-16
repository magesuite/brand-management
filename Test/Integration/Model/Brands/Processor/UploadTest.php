<?php

declare(strict_types=1);

namespace MageSuite\BrandManagement\Test\Integration\Model\Brands\Processor;

class UploadTest extends \PHPUnit\Framework\TestCase
{
    protected const IMAGE_PATH = __DIR__ . '/../../../_files/magento_image.jpg';

    protected ?\Magento\TestFramework\ObjectManager $objectManager = null;

    protected function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\ObjectManager::getInstance();
    }

    public function testBase64UploadTakesExtensionFromImageTypeInsteadOfFileName(): void
    {
        $imageData = $this->objectManager->create(\MageSuite\BrandManagement\Api\Data\BrandImagesInterface::class);
        $imageData->setName('brand_icon.pdf');
        $imageData->setType('image/jpeg');
        $imageData->setBase64EncodedData(base64_encode($this->objectManager->get(\Magento\Framework\Filesystem\Driver\File::class)->fileGetContents(self::IMAGE_PATH)));

        $result = $this->objectManager->create(\MageSuite\BrandManagement\Model\Brands\Processor\Upload::class)->processUpload($imageData);

        $this->assertSame('jpg', $this->objectManager->get(\Magento\Framework\Filesystem\Io\File::class)->getPathInfo($result['file'])['extension']);
        $this->assertTrue($this->objectManager->get(\Magento\Framework\Filesystem::class)->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA)->isFile($result['image']));
    }
}
