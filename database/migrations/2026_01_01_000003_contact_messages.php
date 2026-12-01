<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Schema;

return new class {
    public function up(Schema $schema): void
    {
        $schema->create('contact_messages', [
            'id' => 'pk',
            'name' => 'string:120',
            'email' => 'string:190',
            'subject' => 'string:190',
            'message' => 'text',
            'status' => "string:20 default:new",
            'ip_address' => 'string:45 null',
            'created_at' => 'ts default:now',
        ]);
        $schema->index('contact_messages', ['status']);
    }

    public function down(Schema $schema): void
    {
        Database::execute('DROP TABLE IF EXISTS contact_messages');
    }
};
