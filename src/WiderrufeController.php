<?php declare(strict_types=1);

namespace Bfsgradar\Widerrufsprotokoll;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Daten für die Seite „Widerrufe“ in der Administration. */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class WiderrufeController
{
    private const JE_SEITE = 25;

    public function __construct(private readonly Connection $connection)
    {
    }

    #[Route(path: '/api/_action/bfsgradar/widerrufe', name: 'api.action.bfsgradar.widerrufe', defaults: [PlatformRequest::ATTRIBUTE_ACL => ['order:read']], methods: ['GET'])]
    public function liste(Request $request): JsonResponse
    {
        $wo = $request->query->getBoolean('offen') ? " WHERE mail_kunde IN ('offen', 'fehler')" : '';
        $seite = max(1, $request->query->getInt('seite', 1));

        return new JsonResponse([
            'gesamt' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM bfsgradar_widerruf' . $wo),
            'jeSeite' => self::JE_SEITE,
            'widerrufe' => $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(id)) AS id, eingang, vorname, nachname, email, vertrag, kommentar, mail_kunde, mail_shop FROM bfsgradar_widerruf'
                . $wo . ' ORDER BY eingang DESC, id LIMIT ' . self::JE_SEITE . ' OFFSET ' . (($seite - 1) * self::JE_SEITE)
            ),
        ]);
    }

    #[Route(path: '/api/_action/bfsgradar/widerrufe/{id}/erledigt', name: 'api.action.bfsgradar.widerrufe.erledigt', requirements: ['id' => '[0-9a-f]{32}'], defaults: [PlatformRequest::ATTRIBUTE_ACL => ['order:update']], methods: ['POST'])]
    public function erledigt(string $id): Response
    {
        $n = $this->connection->executeStatement("UPDATE bfsgradar_widerruf SET mail_kunde = 'erledigt' WHERE id = UNHEX(:id) AND mail_kunde IN ('offen', 'fehler')", ['id' => $id]);

        return new Response(null, $n ? Response::HTTP_NO_CONTENT : Response::HTTP_NOT_FOUND);
    }
}
