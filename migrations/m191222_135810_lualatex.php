<?php

use yii\db\Migration;

/**
 * Class m191222_135810_lualatex
 */
class m191222_135810_lualatex extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // Used to adapt the LaTeX templates. LaTeX-based PDF rendering has been removed since,
        // and the templates are dropped by m261224_120000_remove_latex.
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        echo "m191222_135810_lualatex cannot be reverted.\n";

        return false;
    }
}
