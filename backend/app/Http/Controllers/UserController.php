<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserAdminResource;
use App\Models\AuditLog;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * GET /api/usuarios (só o gestor)
     *   ?search=nome ou e-mail   ?profile=voluntario|responsavel|gestor
     *   ?status=ativos|inativos  ?per_page=20 (máx. 100)
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'profile' => ['nullable', Rule::in([Profile::VOLUNTARIO, Profile::RESPONSAVEL, Profile::GESTOR])],
            'status' => ['nullable', Rule::in(['ativos', 'inativos'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $users = User::query()
            ->with('profiles:id,slug,name')
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.mb_strtolower($search).'%';

                $query->where(fn ($w) => $w
                    ->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(email) like ?', [$like]));
            })
            ->when($filters['profile'] ?? null, fn ($query, $slug) => $query->whereHas(
                'profiles',
                fn ($w) => $w->where('slug', $slug)
            ))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'ativos'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return UserAdminResource::collection($users);
    }

    /** POST /api/usuarios (só o gestor): cadastra voluntário e/ou responsável. */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'cpf' => $data['cpf'] ?? null,
                'password' => $data['password'],
                'is_active' => true,
            ]);

            $user->profiles()->sync(Profile::whereIn('slug', $data['profiles'])->pluck('id'));

            return $user;
        });

        AuditLog::record($request, 'user.create', [
            'user_id' => $user->id,
            'profiles' => $data['profiles'],
        ]);

        return (new UserAdminResource($user->load('profiles:id,slug,name')))
            ->response()
            ->setStatusCode(201);
    }

    /** PATCH /api/usuarios/{id} (só o gestor): nome, e-mail, CPF, senha, perfis e situação. */
    public function update(UpdateUserRequest $request, User $user): UserAdminResource
    {
        $data = $request->validated();
        $actor = $request->user();

        $current = $user->profiles()->pluck('slug')->all();
        $final = $current;

        if (array_key_exists('profiles', $data)) {
            // O perfil de gestor não é concedido nem retirado por aqui
            $final = array_values(array_unique(array_merge(
                array_intersect($current, [Profile::GESTOR]),
                $data['profiles'],
            )));
        }

        $profilesChanged = array_diff($current, $final) !== [] || array_diff($final, $current) !== [];
        $deactivating = $user->is_active && array_key_exists('is_active', $data) && ! $data['is_active'];
        $losingResponsible = in_array(Profile::RESPONSAVEL, $current, true)
            && ! in_array(Profile::RESPONSAVEL, $final, true);

        if ($deactivating && $user->id === $actor->id) {
            $this->fail('is_active', 'Você não pode desativar a própria conta.');
        }

        if (($deactivating || $losingResponsible) && $user->managedSpaces()->exists()) {
            $this->fail(
                $deactivating ? 'is_active' : 'profiles',
                'Este usuário é responsável por espaços. Transfira os espaços para outra pessoa antes.'
            );
        }

        DB::transaction(function () use ($user, $data, $final, $profilesChanged) {
            $user->fill(Arr::only($data, ['name', 'email', 'cpf', 'is_active']));

            if (array_key_exists('password', $data)) {
                $user->password = $data['password'];
            }

            $user->save();

            if ($profilesChanged) {
                $user->profiles()->sync(Profile::whereIn('slug', $final)->pluck('id'));
            }
        });

        $passwordChanged = array_key_exists('password', $data);

        // Quem foi desativado, trocou de senha ou mudou de perfil precisa entrar de novo
        if ($deactivating || $passwordChanged || $profilesChanged) {
            $tokens = $user->tokens();

            if ($user->id === $actor->id) {
                $tokens->where('id', '!=', $actor->currentAccessToken()->id); // mantém a sessão atual
            }

            $tokens->delete();
        }

        AuditLog::record($request, 'user.update', [
            'user_id' => $user->id,
            'fields' => array_values(array_diff(array_keys($data), ['password'])),
            'password_reset' => $passwordChanged,
        ]);

        return new UserAdminResource($user->load('profiles:id,slug,name'));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}