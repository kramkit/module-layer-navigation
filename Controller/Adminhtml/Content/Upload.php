<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Adminhtml\Content;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\MediaStorage\Model\File\UploaderFactory;

class Upload extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_LayerNavigation::config';
    private const DIRECTORY = 'wysiwyg/kramkit-navigation';
    private const TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $results,
        private readonly Filesystem $filesystem,
        private readonly UploaderFactory $uploaders
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $response = $this->results->create();
        try {
            $uploader = $this->uploaders->create(['fileId' => 'image']);
            $extension = strtolower((string) $uploader->getFileExtension());
            if (
                !isset(self::TYPES[$extension]) || $uploader->getFileSize() > 5 * 1024 * 1024
                || !$uploader->checkMimeType([self::TYPES[$extension]])
            ) {
                throw new LocalizedException(__('Select a supported image file up to 5 MB.'));
            }
            $uploader->setAllowedExtensions(array_keys(self::TYPES));
            $uploader->setAllowRenameFiles(true);
            $uploader->addValidateCallback('kramkit_image', $this, 'validateImage');
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $name = bin2hex(random_bytes(16)) . '.' . $extension;
            $result = $uploader->save($media->getAbsolutePath(self::DIRECTORY), $name);
            if (empty($result['file'])) {
                throw new LocalizedException(__('The image could not be uploaded.'));
            }
            return $response->setData(['path' => self::DIRECTORY . '/' . basename($result['file'])]);
        } catch (LocalizedException $exception) {
            $message = $exception->getMessage();
        } catch (\Exception) {
            $message = (string) __('The image could not be uploaded.');
        }
        return $response->setHttpResponseCode(400)->setData(['error' => $message]);
    }

    public function validateImage(string $path): void
    {
        $image = @getimagesize($path);
        if (
            $image === false || !in_array($image['mime'], self::TYPES, true)
            || $image[0] > 12000 || $image[1] > 12000 || $image[0] * $image[1] > 40000000
        ) {
            throw new LocalizedException(__('Select a valid PNG, JPEG, GIF, WebP or AVIF image.'));
        }
    }
}
