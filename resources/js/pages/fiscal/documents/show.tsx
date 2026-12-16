import { Head, Link, router } from '@inertiajs/react';
import ConfirmButton from '@/components/confirm-button';
import CorrectionLetterDialog from '@/components/fiscal/correction-letter-dialog';
import { fiscalBreadcrumb } from '@/components/fiscal/fiscal-nav';
import {
    FiscalEnvironmentBadge,
    FiscalStatusBadge,
} from '@/components/fiscal/fiscal-status';
import Heading from '@/components/heading';
import ReasonDialog from '@/components/reason-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/decimal';
import { icmsIndicatorLabel, yesNoValue } from '@/lib/icms';
import {
    cancel,
    correct,
    destroy,
    download,
    edit,
    index,
    issue,
    refresh,
} from '@/routes/fiscal/documents';
import {
    check as checkCorrections,
    download as downloadCorrection,
} from '@/routes/fiscal/documents/corrections';
import type {
    FiscalCorrection,
    FiscalDocumentDetail,
    FiscalDocumentEvent,
    FiscalItemIssue,
} from '@/types';

const correctionTone: Record<string, string> = {
    registered: 'border-emerald-500 text-emerald-700 dark:text-emerald-400',
    pending: 'border-sky-500 text-sky-700 dark:text-sky-400',
    unconfirmed: 'border-amber-500 text-amber-700 dark:text-amber-400',
    rejected: 'border-red-500 text-red-700 dark:text-red-400',
    not_found: 'border-muted-foreground text-muted-foreground',
};

type Preview = {
    blockers: string[];
    problems: string[];
    warnings: string[];
    item_issues: FiscalItemIssue[];
    ready: boolean;
};

/** Em que ponto o documento está. Validação interna nunca é apresentada como aceite da SEFAZ. */
function stageOf(
    document: FiscalDocumentDetail,
    preview: Preview | null,
): { title: string; detail: string; isPositive: boolean } | null {
    const authority = document.type === 'nfse' ? 'autoridade fiscal' : 'SEFAZ';
    const isReady = preview?.ready === true;

    switch (document.status) {
        case 'draft':
            return isReady
                ? {
                      title: 'Validação interna concluída',
                      detail: `Nenhuma pendência conhecida. O documento ainda não foi enviado: a decisão é da ${authority}.`,
                      isPositive: true,
                  }
                : {
                      title: 'Rascunho salvo',
                      detail: 'Há pendências para resolver. Nada foi enviado.',
                      isPositive: false,
                  };
        case 'rejected':
            return {
                title: 'Documento rejeitado',
                detail: isReady
                    ? 'Validação interna concluída com os dados atuais. O documento pode ser reenviado.'
                    : 'Resolva as pendências antes de reenviar.',
                isPositive: false,
            };
        case 'queued':
        case 'processing':
            return {
                title:
                    document.status === 'queued'
                        ? 'Documento na fila de envio'
                        : 'Documento enviado',
                detail: `Ainda sem autorização: aguardando a resposta da ${authority}.`,
                isPositive: false,
            };
        case 'authorized':
            return {
                title: `Documento autorizado pela ${authority}`,
                detail: document.authorization_protocol
                    ? `Protocolo ${document.authorization_protocol}.`
                    : 'Protocolo ainda não informado pelo provedor.',
                isPositive: true,
            };
        default:
            return null;
    }
}

export default function FiscalDocumentShow({
    document,
    events,
    corrections,
    preview,
    abilities,
}: {
    document: FiscalDocumentDetail;
    events: FiscalDocumentEvent[];
    corrections: FiscalCorrection[];
    preview: Preview | null;
    abilities: {
        edit: boolean;
        delete: boolean;
        issue: boolean;
        refresh: boolean;
        cancel: boolean;
        correct: boolean;
        check_correction: boolean;
        download: boolean;
        xml: boolean;
        pdf: boolean;
    };
}) {
    const { formatDateTime } = useTenant();
    const [copied, copy] = useClipboard();
    const title = `${document.type_label} ${document.number ? `nº ${document.number}` : `interno ${document.local_number}`}`;
    const receiver = document.receiver ?? {};
    const stage = stageOf(document, preview);
    const itemIssues = preview?.item_issues ?? [];
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });

    return (
        <>
            <Head title={title} />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <Heading
                            variant="small"
                            title={title}
                            description={`${document.origin_label}${document.origin_reference ? ` — ${document.origin_reference}` : ''} · Interno ${document.local_number}`}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <FiscalStatusBadge
                                status={document.status}
                                label={document.status_label}
                            />
                            <FiscalEnvironmentBadge
                                environment={document.environment}
                            />
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {abilities.edit && (
                            <Button variant="outline" asChild>
                                <Link href={edit(document.id)}>Editar</Link>
                            </Button>
                        )}
                        {abilities.issue && (
                            <Button
                                disabled={preview !== null && !preview.ready}
                                onClick={() => post(issue.url(document.id))}
                            >
                                {document.status === 'draft'
                                    ? 'Emitir documento'
                                    : 'Reenviar documento'}
                            </Button>
                        )}
                        {abilities.refresh && (
                            <Button
                                variant="outline"
                                onClick={() => post(refresh.url(document.id))}
                            >
                                Consultar situação
                            </Button>
                        )}
                        {abilities.download && abilities.xml && (
                            <Button variant="outline" asChild>
                                <a
                                    href={download.url({
                                        document: document.id,
                                        format: 'xml',
                                    })}
                                >
                                    Baixar XML
                                </a>
                            </Button>
                        )}
                        {abilities.download && abilities.pdf && (
                            <Button variant="outline" asChild>
                                <a
                                    href={download.url({
                                        document: document.id,
                                        format: 'pdf',
                                    })}
                                >
                                    Baixar PDF
                                </a>
                            </Button>
                        )}
                        {document.access_key && (
                            <Button
                                variant="outline"
                                onClick={() => copy(document.access_key ?? '')}
                            >
                                {copied === document.access_key
                                    ? 'Chave copiada'
                                    : 'Copiar chave de acesso'}
                            </Button>
                        )}
                        {abilities.correct && (
                            <CorrectionLetterDialog
                                url={correct.url(document.id)}
                                previous={document.correction_letter}
                                count={document.correction_count}
                            />
                        )}
                        {abilities.check_correction && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    post(checkCorrections.url(document.id))
                                }
                            >
                                Conferir carta na SEFAZ
                            </Button>
                        )}
                        {abilities.cancel && (
                            <ReasonDialog
                                url={cancel.url(document.id)}
                                title="Cancelar documento fiscal"
                                description="O cancelamento é pedido à autoridade fiscal pelo provedor e depende do prazo legal. Justificativa entre 15 e 255 caracteres. A venda, o estoque e o financeiro não são alterados."
                                confirmLabel="Solicitar cancelamento"
                                variant="outline"
                            >
                                Cancelar documento
                            </ReasonDialog>
                        )}
                        {abilities.delete && (
                            <ConfirmButton
                                variant="ghost"
                                title="Excluir rascunho?"
                                description="O rascunho nunca foi transmitido e será excluído."
                                confirmLabel="Excluir"
                                route={destroy(document.id)}
                            >
                                Excluir rascunho
                            </ConfirmButton>
                        )}
                    </div>
                </div>

                {stage && (
                    <section
                        aria-label="Etapa do documento"
                        className={`rounded-lg border p-3 text-sm ${stage.isPositive ? 'text-emerald-700 dark:text-emerald-400' : ''}`}
                    >
                        <p className="font-medium">{stage.title}</p>
                        <p>{stage.detail}</p>
                    </section>
                )}

                {document.error_message && (
                    <p className="rounded-lg border border-destructive/40 p-3 text-sm">
                        {document.status === 'communication_failure'
                            ? 'Falha de comunicação: '
                            : document.status === 'rejected'
                              ? 'Motivo da última rejeição: '
                              : 'Motivo informado: '}
                        {document.error_message}
                    </p>
                )}

                {preview &&
                    (preview.blockers.length > 0 ||
                        preview.problems.length > 0) && (
                        <section
                            aria-label="Pendências para emitir"
                            className="space-y-2 rounded-lg border border-amber-500/50 p-4 text-sm"
                        >
                            <h3 className="font-medium">
                                Pendências para emitir
                            </h3>
                            <ul className="list-disc space-y-1 pl-4">
                                {[...preview.blockers, ...preview.problems].map(
                                    (problem) => {
                                        const issue = itemIssues.find(
                                            (item) => item.message === problem,
                                        );

                                        return (
                                            <li key={problem}>
                                                {problem}
                                                {issue && abilities.edit && (
                                                    <>
                                                        {' '}
                                                        <Link
                                                            className="underline underline-offset-4"
                                                            href={`${edit.url(document.id)}#item-${issue.item}-${issue.field}`}
                                                        >
                                                            Corrigir item{' '}
                                                            {issue.item + 1}
                                                        </Link>
                                                    </>
                                                )}
                                            </li>
                                        );
                                    },
                                )}
                            </ul>
                        </section>
                    )}
                {preview && preview.warnings.length > 0 && (
                    <section
                        aria-label="Confira antes de emitir"
                        className="space-y-2 rounded-lg border p-4 text-sm"
                    >
                        <h3 className="font-medium">Confira antes de emitir</h3>
                        <ul className="list-disc space-y-1 pl-4 text-muted-foreground">
                            {preview.warnings.map((warning) => (
                                <li key={warning}>{warning}</li>
                            ))}
                        </ul>
                    </section>
                )}

                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {[
                        ['Valor dos itens', formatMoney(document.items_total)],
                        ['Descontos', formatMoney(document.discount_total)],
                        ['Total', formatMoney(document.total)],
                        [
                            document.type === 'nfse'
                                ? 'Tomador'
                                : 'Destinatário',
                            receiver.name
                                ? `${receiver.name}${receiver.document ? ` — ${receiver.document}` : ''}`
                                : 'Não identificado',
                        ],
                        ...(document.type === 'nfe'
                            ? [
                                  [
                                      'Contribuinte do ICMS',
                                      icmsIndicatorLabel(
                                          receiver.icms_taxpayer_indicator,
                                      ) ?? 'Não informado',
                                  ],
                                  [
                                      'Inscrição estadual',
                                      receiver.state_registration ?? '—',
                                  ],
                                  [
                                      'Consumidor final',
                                      {
                                          '': 'Não informado',
                                          '1': 'Sim',
                                          '0': 'Não',
                                      }[yesNoValue(receiver.final_consumer)] ??
                                          'Não informado',
                                  ],
                              ]
                            : []),
                        [
                            'Número / série',
                            document.number
                                ? `${document.number} / ${document.series ?? '—'}`
                                : '—',
                        ],
                        ['Protocolo', document.authorization_protocol ?? '—'],
                        [
                            'Emitido em',
                            document.issued_at
                                ? formatDateTime(document.issued_at)
                                : '—',
                        ],
                        [
                            'Enviado em',
                            document.submitted_at
                                ? formatDateTime(document.submitted_at)
                                : '—',
                        ],
                        [
                            'Cancelado em',
                            document.cancelled_at
                                ? formatDateTime(document.cancelled_at)
                                : '—',
                        ],
                        ['Chave de acesso', document.access_key ?? '—'],
                        ['Criado por', document.created_by_name ?? '—'],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-lg border p-3">
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="font-medium break-all">{value}</dd>
                        </div>
                    ))}
                </dl>

                {document.cancel_reason && (
                    <p className="text-sm">
                        Justificativa do cancelamento: {document.cancel_reason}
                    </p>
                )}

                {corrections.length > 0 && (
                    <section
                        aria-label="Cartas de correção"
                        className="space-y-2"
                    >
                        <h3 className="font-medium">Cartas de correção</h3>
                        {document.correction_letter && (
                            <p className="text-sm text-muted-foreground">
                                Vigente: nº {document.correction_count}
                                {document.corrected_at
                                    ? `, registrada em ${formatDateTime(document.corrected_at)}`
                                    : ''}
                                . Só cartas registradas na SEFAZ valem.
                            </p>
                        )}
                        <ol className="divide-y rounded-lg border text-sm">
                            {corrections.map((correction) => (
                                <li
                                    key={correction.id}
                                    className="space-y-1 p-3"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge
                                            variant="outline"
                                            className={
                                                correctionTone[
                                                    correction.status
                                                ]
                                            }
                                        >
                                            {correction.status_label}
                                        </Badge>
                                        {correction.sequence && (
                                            <span className="font-medium">
                                                nº {correction.sequence}
                                            </span>
                                        )}
                                        {correction.protocol && (
                                            <span className="text-xs text-muted-foreground">
                                                Protocolo {correction.protocol}
                                            </span>
                                        )}
                                        <span className="text-xs text-muted-foreground">
                                            {formatDateTime(
                                                correction.requested_at,
                                            )}
                                            {correction.user_name
                                                ? ` · ${correction.user_name}`
                                                : ''}
                                        </span>
                                        {abilities.download &&
                                            correction.has_xml && (
                                                <span className="ml-auto flex gap-3 text-xs">
                                                    <a
                                                        className="underline underline-offset-4"
                                                        href={downloadCorrection.url(
                                                            {
                                                                document:
                                                                    document.id,
                                                                correction:
                                                                    correction.id,
                                                                format: 'xml',
                                                            },
                                                        )}
                                                    >
                                                        XML
                                                    </a>
                                                    <a
                                                        className="underline underline-offset-4"
                                                        href={downloadCorrection.url(
                                                            {
                                                                document:
                                                                    document.id,
                                                                correction:
                                                                    correction.id,
                                                                format: 'pdf',
                                                            },
                                                        )}
                                                    >
                                                        PDF
                                                    </a>
                                                </span>
                                            )}
                                    </div>
                                    <p className="whitespace-pre-line text-muted-foreground">
                                        {correction.letter}
                                    </p>
                                    {correction.message &&
                                        correction.status !== 'registered' && (
                                            <p className="text-xs text-muted-foreground">
                                                {correction.message}
                                            </p>
                                        )}
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                <section aria-label="Itens" className="space-y-2">
                    <h3 className="font-medium">Itens</h3>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="p-3">Descrição</th>
                                    <th className="p-3">Dados fiscais</th>
                                    <th className="p-3 text-right">Qtd.</th>
                                    <th className="p-3 text-right">Unitário</th>
                                    <th className="p-3 text-right">Desconto</th>
                                </tr>
                            </thead>
                            <tbody>
                                {document.items.map((item, position) => (
                                    <tr
                                        key={position}
                                        className="border-t align-top"
                                    >
                                        <td className="p-3">
                                            {item.description}
                                        </td>
                                        <td className="p-3 text-xs text-muted-foreground">
                                            {document.type === 'nfse'
                                                ? `LC 116: ${item.service_code ?? document.tax_data?.service_code ?? 'padrão'}`
                                                : [
                                                      `NCM ${item.ncm ?? '—'}`,
                                                      `CFOP ${item.cfop ?? 'padrão'}`,
                                                      `Origem ${item.origin ?? 'padrão'}`,
                                                      `ICMS ${item.icms_situation ?? 'padrão'}`,
                                                      `cBenef ${item.c_benef ?? '—'}`,
                                                      ...(item.ibs_cbs_cst
                                                          ? [
                                                                `IBS/CBS ${item.ibs_cbs_cst}/${item.ibs_cbs_classification ?? '—'}`,
                                                            ]
                                                          : []),
                                                  ].join(' · ')}
                                            {itemIssues
                                                .filter(
                                                    (issue) =>
                                                        issue.item === position,
                                                )
                                                .map((issue) => (
                                                    <span
                                                        key={issue.message}
                                                        className="block text-destructive"
                                                    >
                                                        {issue.message}
                                                    </span>
                                                ))}
                                        </td>
                                        <td className="p-3 text-right">
                                            {item.quantity} {item.unit ?? ''}
                                        </td>
                                        <td className="p-3 text-right">
                                            {formatMoney(item.unit_price)}
                                        </td>
                                        <td className="p-3 text-right">
                                            {formatMoney(item.discount ?? '0')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {document.description && (
                        <p className="text-sm">
                            Discriminação: {document.description}
                        </p>
                    )}
                    {document.notes && (
                        <p className="text-sm">
                            Informações complementares: {document.notes}
                        </p>
                    )}
                </section>

                <details className="rounded-lg border p-3 text-sm">
                    <summary className="cursor-pointer text-muted-foreground">
                        Dados técnicos (para o suporte)
                    </summary>
                    <dl className="mt-2 space-y-1 text-xs break-all text-muted-foreground">
                        <div>
                            <dt className="inline">
                                Identificador de integração:{' '}
                            </dt>
                            <dd className="inline">
                                {document.integration_id}
                            </dd>
                        </div>
                        <div>
                            <dt className="inline">
                                Integridade do XML (SHA-256):{' '}
                            </dt>
                            <dd className="inline">
                                {document.xml_sha256 ?? '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="inline">
                                Integridade do PDF (SHA-256):{' '}
                            </dt>
                            <dd className="inline">
                                {document.pdf_sha256 ?? '—'}
                            </dd>
                        </div>
                    </dl>
                </details>

                <section aria-label="Histórico" className="space-y-2">
                    <h3 className="font-medium">Histórico</h3>
                    <ol className="divide-y rounded-lg border text-sm">
                        {events.map((event) => (
                            <li key={event.id} className="p-3">
                                <span className="text-xs text-muted-foreground">
                                    {event.created_at
                                        ? formatDateTime(event.created_at)
                                        : ''}
                                    {event.user_name
                                        ? ` · ${event.user_name}`
                                        : ' · Sistema'}
                                </span>
                                <span className="block">
                                    {event.description}
                                </span>
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </>
    );
}

FiscalDocumentShow.layout = {
    breadcrumbs: [
        fiscalBreadcrumb,
        { title: 'Documentos', href: index() },
        { title: 'Documento', href: '#' },
    ],
};
