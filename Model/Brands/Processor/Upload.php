<?php

declare(strict_types=1);

namespace MageSuite\BrandManagement\Model\Brands\Processor;

class Upload
{
    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'gif', 'png', 'svg'];

    protected const MIME_TYPE_EXTENSION_MAP = [
        'image/jpg' => 'jpg',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/png' => 'png',
    ];

    protected const FILE_IDS = ['brand_icon', 'brand_additional_icon'];

    protected const TMP_FILE_PREFIX_LENGTH = 7;

    public function __construct(
        protected \Magento\Framework\Filesystem $filesystem,
        protected \MageSuite\BrandManagement\Model\BrandsFactory $brand,
        protected \Magento\Framework\Api\ImageContentValidatorInterface $imageContentValidator,
        protected \Psr\Log\LoggerInterface $logger,
        protected \Magento\Framework\Api\Uploader $uploader,
        protected \Magento\Framework\App\RequestInterface $request,
        protected \Magento\Framework\Math\Random $random,
        protected \Magento\Framework\Filesystem\Io\File $fileIo
    ) {
    }

    public function processUpload(?\Magento\Framework\Api\Data\ImageContentInterface $imageData = null): string|array|false
    {
        $fileAttributes = $imageData ? $this->prepareUploadBase64Encoded($imageData) : $this->prepareUploadImage();

        try {
            $result = $this->saveFile($fileAttributes);

            if ($imageData) {
                return $this->uploader->getUploadedFileName();
            }

            return $this->prepareResult($result);
        } catch (\Exception $e) {
            $this->logger->critical($e);
        }

        return false;
    }

    public function prepareUploadImage(): array
    {
        $result = null;

        foreach (self::FILE_IDS as $fileId) {
            $file = $this->request->getFiles($fileId);
            $result = $file ? ['tmp_name' => $file['tmp_name'], 'name' => $file['name']] : $result;
        }

        return $result ?? ['error' => __('Image file has been not uploaded'), 'errorcode' => __('Image file has been not uploaded')];
    }

    public function prepareUploadBase64Encoded(\Magento\Framework\Api\Data\ImageContentInterface $imageData): array
    {
        if (!$this->imageContentValidator->isValid($imageData)) {
            throw new \Magento\Framework\Exception\InputException(__('The image content is invalid. Verify the content and try again.'));
        }

        $fileContent = base64_decode($imageData->getBase64EncodedData(), true);
        $tmpDirectory = $this->filesystem->getDirectoryWrite(\Magento\Framework\App\Filesystem\DirectoryList::SYS_TMP);
        $fileName = $this->getFileName($imageData);
        $tmpFileName = sprintf('%s.%s', $this->random->getRandomString(self::TMP_FILE_PREFIX_LENGTH), $fileName);
        $tmpDirectory->writeFile($tmpFileName, $fileContent);

        return [
            'tmp_name' => $tmpDirectory->getAbsolutePath() . $tmpFileName,
            'name' => $fileName,
        ];
    }

    protected function saveFile(array $fileAttributes): array|false
    {
        $this->uploader->processFileAttributes($fileAttributes);
        $this->uploader->setAllowedExtensions(self::ALLOWED_EXTENSIONS);
        $this->uploader->setFilesDispersion(false);
        $this->uploader->setFilenamesCaseSensitivity(false);
        $this->uploader->setAllowRenameFiles(true);
        $destinationFolder = $this->filesystem->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA)->getAbsolutePath('brands/');

        return $this->uploader->save($destinationFolder, $fileAttributes['name'] ?? null);
    }

    protected function prepareResult(array|false $result): array
    {
        if (!$result) {
            throw new \Magento\Framework\Exception\LocalizedException(__('File can not be saved to the destination folder.'));
        }

        $result['tmp_name'] = str_replace('\\', '/', $result['tmp_name']);
        $result['path'] = str_replace('\\', '/', $result['path']);
        $result['url'] = $this->brand->create()->getBrandIconUrl($this->uploader->getUploadedFileName());
        $result['name'] = $result['file'];

        return $result;
    }

    protected function getFileName(\Magento\Framework\Api\Data\ImageContentInterface $imageContent): string
    {
        $extension = $this->getMimeTypeExtension((string)$imageContent->getType());

        if (!$extension) {
            throw new \Magento\Framework\Exception\InputException(__('Cannot recognize image extension.'));
        }

        return sprintf('%s.%s', $this->fileIo->getPathInfo((string)$imageContent->getName())['filename'], $extension);
    }

    protected function getMimeTypeExtension(string $mimeType): string
    {
        return self::MIME_TYPE_EXTENSION_MAP[$mimeType] ?? '';
    }
}
