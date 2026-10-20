<?php

namespace Tests\Unit;

use App\Services\DocumentHash;
use PHPUnit\Framework\TestCase;

class DocumentHashTest extends TestCase
{
    public function test_object_key_order_does_not_change_document_hash_but_list_order_does(): void
    {
        $first = ['title'=>'Angebot', 'content'=>['color'=>'green','blocks'=>[['id'=>'a'],['id'=>'b']]]];
        $reordered = ['content'=>['blocks'=>[['id'=>'a'],['id'=>'b']],'color'=>'green'],'title'=>'Angebot'];
        $this->assertSame(DocumentHash::make($first), DocumentHash::make($reordered));
        $reordered['content']['blocks'] = array_reverse($reordered['content']['blocks']);
        $this->assertNotSame(DocumentHash::make($first), DocumentHash::make($reordered));
    }
}
