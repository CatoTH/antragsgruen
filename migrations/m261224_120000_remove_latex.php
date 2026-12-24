<?php

declare(strict_types=1);

use app\models\settings\AntragsgruenApp;
use yii\db\Migration;

/**
 * LaTeX-based PDF rendering has been removed.
 * Motion types that still used a LaTeX template fall back to the default PDF layout:
 * the Weasyprint default layout if Weasyprint is configured, the default TCPDF layout otherwise.
 */
class m261224_120000_remove_latex extends Migration
{
    // Mirrors IPDFLayout::LAYOUT_TCPDF_DEFAULT and IPDFLayout::LAYOUT_WEASYPRINT_DEFAULT
    private const LAYOUT_TCPDF_DEFAULT = 0;
    private const LAYOUT_WEASYPRINT_DEFAULT = 3;

    /**
     * {@inheritdoc}
     */
    public function safeUp(): void
    {
        $fallbackLayout = (AntragsgruenApp::getInstance()->weasyprintPath ? self::LAYOUT_WEASYPRINT_DEFAULT : self::LAYOUT_TCPDF_DEFAULT);
        $this->update('consultationMotionType', ['pdfLayout' => $fallbackLayout], ['not', ['texTemplateId' => null]]);

        // The name of the foreign key may differ on old installations, so it is looked up instead of hard-coded
        $schema = $this->db->getTableSchema('consultationMotionType', true);
        foreach ($schema->foreignKeys ?? [] as $fkName => $fk) {
            if (in_array('texTemplateId', array_keys($fk), true)) {
                $this->dropForeignKey((string)$fkName, 'consultationMotionType');
            }
        }
        $this->dropColumn('consultationMotionType', 'texTemplateId');

        $this->dropTable('texTemplate');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown(): void
    {
        // Only the schema is restored; neither the templates nor the motion types' template assignments can be recovered.
        $this->createTable('texTemplate', [
            'id' => 'INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY',
            'siteId' => 'INT(11) DEFAULT NULL',
            'title' => 'VARCHAR(100) NOT NULL',
            'texLayout' => 'TEXT NOT NULL',
            'texContent' => 'TEXT NOT NULL',
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->createIndex('siteId', 'texTemplate', 'siteId');
        $this->addForeignKey('texTemplate_ibfk_1', 'texTemplate', 'siteId', 'site', 'id');

        $this->addColumn('consultationMotionType', 'texTemplateId', 'INT(11) DEFAULT NULL AFTER pdfLayout');
        $this->createIndex('texLayout', 'consultationMotionType', 'texTemplateId');
        $this->addForeignKey('consultationMotionType_ibfk_2', 'consultationMotionType', 'texTemplateId', 'texTemplate', 'id');
    }
}
