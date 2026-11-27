<?php
/**
 *
 * Licensed to the Apache Software Foundation (ASF) under one
 * or more contributor license agreements.  See the NOTICE file
 * distributed with this work for additional information
 * regarding copyright ownership.  The ASF licenses this file
 * to you under the Apache License, Version 2.0 (the
 * "License"); you may not use this file except in compliance
 * with the License.  You may obtain a copy of the License at
 *
 *   http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing,
 * software distributed under the License is distributed on an
 * "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY
 * KIND, either express or implied.  See the License for the
 * specific language governing permissions and limitations
 * under the License.
 *
 * @license http://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
 * @version //autogentag//
 * @filesource
 * @package Mail
 * @subpackage Tests
 */

require_once __DIR__ . '/fake_imap_test_case.php';

/**
 * Tests for the values of the selected mailbox of ezcMailImapTransport.
 *
 * @package Mail
 * @subpackage Tests
 */
class ezcMailTransportImapProcessingTest extends ezcMailTransportImapLocalTestCase
{
    public function testValuesOfSelectedMailbox()
    {
        $config = $this->mailboxConfig();
        $config['mailboxes']['INBOX']['uidnext'] = 42;
        $config['mailboxes']['INBOX']['messages'][] = array( 'uid' => 9, 'flags' => array(), 'raw' => $this->rawMessage( 'Third', 'Body three' ) );
        $imap = $this->createTransport( $this->startServer( $config ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );

        $this->assertSame( 1700000000, $imap->uidValidity );
        $this->assertSame( 42, $imap->uidNext );
        $this->assertSame( 3, $imap->messageCount );
        $this->assertTrue( isset( $imap->uidValidity ) );
        $this->assertTrue( isset( $imap->uidNext ) );
        $this->assertTrue( isset( $imap->messageCount ) );
    }

    public function testValuesOfMailboxSelectedReadOnly()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX', true );

        $this->assertSame( 1700000000, $imap->uidValidity );
        $this->assertSame( 8, $imap->uidNext );
        $this->assertSame( 2, $imap->messageCount );
    }

    public function testRecreatedMailboxAnnouncesNewUidValidity()
    {
        $config = $this->mailboxConfig();
        $config['mailboxes']['Work'] = array( 'uidvalidity' => 1600000000, 'uidnext' => 5, 'messages' => array() );
        $imap = $this->createTransport( $this->startServer( $config ) );
        $imap->authenticate( self::USER, self::PASSWORD );

        $imap->selectMailbox( 'Work' );
        $this->assertSame( 1600000000, $imap->uidValidity );
        $this->assertSame( 5, $imap->uidNext );

        $imap->selectMailbox( 'INBOX' );
        $imap->deleteMailbox( 'Work' );
        $imap->createMailbox( 'Work' );
        $imap->selectMailbox( 'Work' );

        $this->assertNotSame( 1600000000, $imap->uidValidity );
        $this->assertIsInt( $imap->uidValidity );
        $this->assertSame( 1, $imap->uidNext );
        $this->assertSame( 0, $imap->messageCount );
    }

    public function testNoValuesWithoutSelectedMailbox()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $this->assertNull( $imap->uidValidity );
        $this->assertNull( $imap->uidNext );
        $this->assertNull( $imap->messageCount );
        $this->assertFalse( isset( $imap->uidValidity ) );
        $this->assertFalse( isset( $imap->uidNext ) );
        $this->assertFalse( isset( $imap->messageCount ) );

        $imap->authenticate( self::USER, self::PASSWORD );
        $this->assertNull( $imap->uidValidity );
    }

    public function testFailedSelectionClearsValues()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );
        $this->assertSame( 1700000000, $imap->uidValidity );

        try
        {
            $imap->selectMailbox( 'Missing' );
            $this->fail( 'Expected exception not thrown' );
        }
        catch ( ezcMailTransportException $e )
        {
        }
        $this->assertNull( $imap->uidValidity );
        $this->assertNull( $imap->uidNext );
        $this->assertNull( $imap->messageCount );
        $this->assertFalse( isset( $imap->messageCount ) );
    }

    public function testDisconnectClearsValues()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );
        $this->assertSame( 2, $imap->messageCount );

        $imap->disconnect();
        $this->assertNull( $imap->uidValidity );
        $this->assertNull( $imap->uidNext );
        $this->assertNull( $imap->messageCount );
    }
}
