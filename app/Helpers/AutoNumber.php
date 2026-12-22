<?php

/**

 * Auto Number Generator

 * Generates prefixed sequential numbers: ORD-000001, TRP-000001, etc.

 */



declare(strict_types=1);



class AutoNumber

{

    /** Generate next number for a type */

    public static function next(string $type): string

    {

        $owned = Database::beginTransactionIfNeeded();

        try {

            $seq = Database::fetchOne(

                'SELECT * FROM auto_sequences WHERE type = ? FOR UPDATE',

                [$type]

            );



            if (!$seq) {

                throw new RuntimeException("Sequence type '$type' not found.");

            }



            $nextNum = (int) $seq['last_number'] + 1;



            Database::update('auto_sequences', [

                'last_number' => $nextNum,

            ], 'type = ?', [$type]);



            Database::commitIfNeeded($owned);



            return $seq['prefix'] . str_pad((string) $nextNum, (int) $seq['padding'], '0', STR_PAD_LEFT);

        } catch (Exception $e) {

            Database::rollbackIfNeeded($owned);

            throw $e;

        }

    }



    /** Preview next number without incrementing */

    public static function preview(string $type): string

    {

        $seq = Database::fetchOne('SELECT * FROM auto_sequences WHERE type = ?', [$type]);

        if (!$seq) {

            return '';

        }

        $nextNum = (int) $seq['last_number'] + 1;

        return $seq['prefix'] . str_pad((string) $nextNum, (int) $seq['padding'], '0', STR_PAD_LEFT);

    }

}

