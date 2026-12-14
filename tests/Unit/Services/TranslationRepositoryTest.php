<?php

namespace Nwidart\Modules\Language\Tests\Unit\Services;

use Illuminate\Translation\FileLoader;
use Nwidart\Modules\Language\Contracts\TranslationInterface;
use Nwidart\Modules\Language\Services\TranslationLoader;
use Nwidart\Modules\Language\Services\TranslationRepository;
use Nwidart\Modules\Language\Services\Translator;
use Nwidart\Modules\Language\Tests\TestCase;
use PHPUnit\Framework\Attributes\Depends;

class TranslationRepositoryTest extends TestCase
{
    /**
     * @return TranslationInterface
     */
    public function testCreateInstance(): TranslationInterface
    {
        $repository = resolve(TranslationInterface::class);
        $this->assertInstanceOf(TranslationRepository::class, $repository);

        return $repository;
    }

    /**
     * @param TranslationInterface $repository
     */
    #[Depends('testCreateInstance')]
    public function testCleanUp($repository)
    {
        $data = $repository->cleanUp('test');

        $this->assertIsBool($data);
    }

    /**
     * @param TranslationInterface $repository
     * @return TranslationInterface
     */
    #[Depends('testCreateInstance')]
    public function testBuildFileTranslatorSuccess($repository): TranslationInterface
    {
        $fileTranslator = $repository::buildFileTranslator();

        $this->assertInstanceOf(Translator::class, $fileTranslator);
        // The file translator must read lang files directly, not through the database loader.
        $this->assertInstanceOf(FileLoader::class, $fileTranslator->getLoader());
        $this->assertNotInstanceOf(TranslationLoader::class, $fileTranslator->getLoader());

        return $repository;
    }

    /**
     * @param TranslationInterface $repository
     * @return TranslationInterface
     */
    #[Depends('testBuildFileTranslatorSuccess')]
    public function testGetDefaultLangList($repository): TranslationInterface
    {
        $data = $repository->getDefaultLangList([]);

        $this->assertIsArray($data);

        return $repository;
    }

    /**
     * @param TranslationInterface $repository
     */
    #[Depends('testBuildFileTranslatorSuccess')]
    public function testGetDefaultLangListByFilter($repository)
    {
        $data = $repository->getDefaultLangList(['blog']);

        $this->assertIsArray($data);
    }

    /**
     * @param TranslationInterface $repository
     */
    #[Depends('testBuildFileTranslatorSuccess')]
    public function testAddNamespaceNotExistLocation($repository)
    {
        $repository->getTranslator()->getLoader()->addNamespace('test_fake', 'test_fake_location');
        $data = $repository->getDefaultLangList([]);

        $this->assertIsArray($data);
    }

    /**
     * @param TranslationInterface $repository
     */
    #[Depends('testBuildFileTranslatorSuccess')]
    public function testMigrateToDatabase($repository)
    {
        $data = $repository->migrateToDatabase([]);

        $this->assertIsBool($data);
    }

    /**
     * @param TranslationInterface $repository
     */
    #[Depends('testBuildFileTranslatorSuccess')]
    public function testMigrateToDatabaseWithFilters($repository)
    {
        $data = $repository->migrateToDatabase(['blog']);

        $this->assertIsBool($data);
    }

    /**
     * @param TranslationInterface $repository
     */
    #[Depends('testBuildFileTranslatorSuccess')]
    public function testConvertToSimpleArray($repository)
    {
        $data = $repository->convertToSimpleArray([
            'test' => [
                '123' => [
                    '456' => 'abc',
                ],
            ],
        ]);

        $this->assertIsArray($data);
        $this->assertArrayHasKey('test.123.456', $data);
        $this->assertEquals('abc', $data['test.123.456']);
    }
}
