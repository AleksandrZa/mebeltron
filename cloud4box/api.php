<?php
require __DIR__.'/cms.php';
try{api();}catch(Throwable $e){error_log($e->getMessage());fail(500,'Не удалось сохранить данные. Изменения не подтверждены. Попробуйте ещё раз.');}
