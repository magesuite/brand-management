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
        $imageContent = $this->objectManager->create(\Magento\Framework\Api\Data\ImageContentInterface::class);
        $imageContent->setName('brand_icon.png');
        $imageContent->setType('image/jpeg');
        $imageContent->setBase64EncodedData(base64_encode($this->objectManager->get(\Magento\Framework\Filesystem\Driver\File::class)->fileGetContents(self::IMAGE_PATH)));

        $fileName = $this->objectManager->create(\MageSuite\BrandManagement\Model\Brands\Processor\Upload::class)->processUpload($imageContent);

        $this->assertSame('jpg', $this->objectManager->get(\Magento\Framework\Filesystem\Io\File::class)->getPathInfo($fileName)['extension']);
        $this->assertTrue($this->objectManager->get(\Magento\Framework\Filesystem::class)->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA)->isFile(sprintf('brands/%s', $fileName)));
    }
}
