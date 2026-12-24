<?php

use yii\db\Migration;

class m200107_113326_motionSectionSettings extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('consultationSettingsMotionSection', 'settings', 'TEXT DEFAULT NULL');

        // The LaTeX templates used to be adapted here as well. LaTeX-based PDF rendering has been removed since,
        // and the templates are dropped by m261224_120000_remove_latex.
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('consultationSettingsMotionSection', 'settings');
    }
}
