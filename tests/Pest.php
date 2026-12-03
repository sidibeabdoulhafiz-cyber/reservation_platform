<?php

/*
| Configuration Pest : les tests du dossier Feature utilisent l'application Laravel.
| Les tests existants (classes PHPUnit) fonctionnent tels quels ; les nouveaux peuvent s'écrire en style Pest.
*/

pest()->extend(Tests\TestCase::class)->in('Feature');
