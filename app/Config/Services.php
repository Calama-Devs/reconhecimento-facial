<?php

namespace Config;

use App\Libraries\CofreFotos;
use App\Reconhecimento\MotorReconhecimento;
use App\Reconhecimento\MotorServicoFacial;
use App\Services\AcessoService;
use App\Services\AuditoriaAutenticacaoService;
use App\Services\AuditoriaService;
use App\Services\ContaService;
use App\Services\CorreioService;
use App\Services\FotoFacialService;
use App\Services\IdentificacaoService;
use App\Services\IndiceFacialService;
use App\Services\LaboratorioService;
use App\Services\MenuService;
use App\Services\PessoaService;
use App\Services\RecuperacaoSenhaService;
use App\Services\RostoService;
use CodeIgniter\Config\BaseService;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need. An example has been included with the general
 * method format you should use for your service methods. For more examples,
 * see the core Services file at system/Config/Services.php.
 */
class Services extends BaseService
{
    /*
     * public static function example($getShared = true)
     * {
     *     if ($getShared) {
     *         return static::getSharedInstance('example');
     *     }
     *
     *     return new \CodeIgniter\Example();
     * }
     */

    /**
     * Menu lateral filtrado pelas permissões da conta logada.
     */
    public static function menu(?Menu $configuracao = null, bool $getShared = true): MenuService
    {
        if ($getShared) {
            return static::getSharedInstance('menu', $configuracao);
        }

        return new MenuService($configuracao);
    }

    /**
     * Auditoria só de inclusão com encadeamento de hash: service('auditoria')->registrar([...]).
     */
    public static function auditoria(bool $getShared = true): AuditoriaService
    {
        if ($getShared) {
            return static::getSharedInstance('auditoria');
        }

        return new AuditoriaService();
    }

    /**
     * Auditoria de login, falha de login e logout (ligada em Config\Events).
     */
    public static function contas(bool $getShared = true): ContaService
    {
        if ($getShared) {
            return static::getSharedInstance('contas');
        }

        return new ContaService(service('auditoria'), Database::connect(), service('passwords'));
    }

    public static function cofreFotos(bool $getShared = true): CofreFotos
    {
        if ($getShared) {
            return static::getSharedInstance('cofreFotos');
        }

        return new CofreFotos(config('Fotos'));
    }

    /**
     * Motor de reconhecimento da web, do celular e do RIF: hoje, o serviço facial próprio.
     */
    public static function motorReconhecimento(bool $getShared = true): MotorReconhecimento
    {
        if ($getShared) {
            return static::getSharedInstance('motorReconhecimento');
        }

        return new MotorServicoFacial(config('ServicoFacial'), Services::curlrequest([], null, null, false));
    }

    public static function indiceFacial(bool $getShared = true): IndiceFacialService
    {
        if ($getShared) {
            return static::getSharedInstance('indiceFacial');
        }

        return new IndiceFacialService(service('motorReconhecimento'), Database::connect());
    }

    public static function identificacao(bool $getShared = true): IdentificacaoService
    {
        if ($getShared) {
            return static::getSharedInstance('identificacao');
        }

        return new IdentificacaoService(
            service('auditoria'),
            Database::connect(),
            service('cofreFotos'),
            service('motorReconhecimento'),
            service('indiceFacial'),
            config('Reconhecimento'),
        );
    }

    public static function fotosFaciais(bool $getShared = true): FotoFacialService
    {
        if ($getShared) {
            return static::getSharedInstance('fotosFaciais');
        }

        return new FotoFacialService(
            service('auditoria'),
            Database::connect(),
            service('cofreFotos'),
            service('motorReconhecimento'),
        );
    }

    public static function laboratorio(bool $getShared = true): LaboratorioService
    {
        if ($getShared) {
            return static::getSharedInstance('laboratorio');
        }

        return new LaboratorioService(service('cofreFotos'), service('motorReconhecimento'), config('Reconhecimento'));
    }

    public static function rostos(bool $getShared = true): RostoService
    {
        if ($getShared) {
            return static::getSharedInstance('rostos');
        }

        return new RostoService(
            service('auditoria'),
            Database::connect(),
            service('cofreFotos'),
            service('motorReconhecimento'),
            config('CadastroRosto'),
        );
    }

    public static function pessoas(bool $getShared = true): PessoaService
    {
        if ($getShared) {
            return static::getSharedInstance('pessoas');
        }

        return new PessoaService(service('auditoria'), Database::connect());
    }

    public static function correio(bool $getShared = true): CorreioService
    {
        if ($getShared) {
            return static::getSharedInstance('correio');
        }

        return new CorreioService(service('email'), config('Email'));
    }

    public static function recuperacaoSenha(bool $getShared = true): RecuperacaoSenhaService
    {
        if ($getShared) {
            return static::getSharedInstance('recuperacaoSenha');
        }

        return new RecuperacaoSenhaService(
            service('auditoria'),
            service('correio'),
            Database::connect(),
            service('passwords'),
        );
    }

    public static function acessos(bool $getShared = true): AcessoService
    {
        if ($getShared) {
            return static::getSharedInstance('acessos');
        }

        return new AcessoService(service('auditoria'), service('contas'), Database::connect());
    }

    public static function auditoriaAutenticacao(bool $getShared = true): AuditoriaAutenticacaoService
    {
        if ($getShared) {
            return static::getSharedInstance('auditoriaAutenticacao');
        }

        return new AuditoriaAutenticacaoService(service('auditoria'));
    }
}
