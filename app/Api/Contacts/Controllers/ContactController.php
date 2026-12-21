<?php

namespace App\Api\Contacts\Controllers;

use App\Api\ApiResponse;
use App\Api\Contacts\Requests\AddContactPhotoRequest;
use App\Api\Contacts\Requests\GetContactPhotosRequest;
use App\Api\Contacts\Requests\StoreAddressBookRequest;
use App\Api\Contacts\Requests\StoreContactRequest;
use App\Api\Contacts\Requests\UpdateAddressBookRequest;
use App\Api\Contacts\Requests\UpdateContactRequest;
use App\Api\Contacts\Resources\AddressBookResource;
use App\Api\Contacts\Resources\ContactResource;
use App\Api\Contacts\Services\ContactService;
use App\Api\HandlesApiAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactController
{
    use HandlesApiAuth;

    public function __construct(private readonly ContactService $contactService) {}

    /**
     * @OA\Get(
     *     path="/address-books",
     *     operationId="contactAddressBookIndex",
     *     summary="List address books",
     *     description="Returns the user's CardDAV address books. Use the id as addressBookId in the other contact operations.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Address books retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/AddressBook"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listAddressBooks(Request $request): JsonResponse
    {
        return ApiResponse::success(
            AddressBookResource::collection($this->contactService->listAddressBooks($request->user())),
            'Address books retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/address-books",
     *     operationId="contactAddressBookStore",
     *     summary="Create an address book",
     *     description="Creates an empty address book. Names must be unique per user (409 otherwise).",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", description="The address book name.", type="string", maxLength=255, example="My Contacts")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Address Book created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/AddressBook")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=409, description="Address Book already exists", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function storeAddressBook(StoreAddressBookRequest $request): JsonResponse
    {
        $data = $request->validated();

        $addressBook = $this->contactService->createAddressBook($request->user(), $data);

        return ApiResponse::success(new AddressBookResource($addressBook), 'Address Book created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/address-books/{addressBookId}",
     *     operationId="contactAddressBookUpdate",
     *     summary="Change an address book's colour",
     *     description="Sets an address book's display colour; it cannot rename it.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="An address book id from contactAddressBookIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="color", type="string", pattern="^(#[0-9A-Fa-f]{6}|var\(--color-c-neutral-2\))$", description="Hex colour; the CSS variable is what app builds up to 1.1.4 send for an address book without a colour and changes nothing", example="#FF5733")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Address book updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/AddressBook")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function updateAddressBook(UpdateAddressBookRequest $request, int $addressBookId): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $addressBook = $this->contactService->updateAddressBookColor($request->user(), $addressBook, $request->validated('color'));

        return ApiResponse::success(new AddressBookResource($addressBook), 'Address book updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/address-books/{addressBookId}",
     *     operationId="contactAddressBookDestroy",
     *     summary="Delete an address book and its contacts",
     *     description="Deletes an address book with every contact in it, permanently.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="An address book id from contactAddressBookIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Address Book deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroyAddressBook(Request $request, int $addressBookId): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $this->contactService->destroyAddressBook($request->user(), $addressBook);

        return ApiResponse::success(null, 'Address Book deleted successfully.');
    }

    /**
     * @OA\Get(
     *     path="/address-books/contacts",
     *     operationId="contactIndex",
     *     summary="List all contacts",
     *     description="Returns every contact in all of the user's address books, without photos (has_photo says whether there is one; fetch them with contactPhotoIndex). There is no search or paging; filter the result yourself.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Contacts retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Contact"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function listContacts(Request $request): JsonResponse
    {
        return ApiResponse::success(
            ContactResource::collection($this->contactService->listContacts($request->user())),
            'Contacts retrieved successfully.'
        );
    }

    /**
     * @OA\Post(
     *     path="/address-books/contacts/photos",
     *     operationId="contactPhotoIndex",
     *     summary="Get contact photos",
     *     description="Returns the photos of up to 10 contacts as data URIs, keyed by contact uri; contacts without a photo are left out.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"contacts"},
     *
     *             @OA\Property(
     *                 property="contacts", description="Up to 10 contacts, each with address_book_id and uri from contactIndex.",
     *                 type="array",
     *                 maxItems=10,
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="address_book_id", type="integer", example=1),
     *                     @OA\Property(property="uri", type="string", example="contact123.vcf")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Contact photos retrieved successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", type="object", @OA\AdditionalProperties(type="string", format="uri"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function getContactPhotos(GetContactPhotosRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->contactService->getContactPhotos($request->user(), $request->validated('contacts'))
        );
    }

    /**
     * @OA\Post(
     *     path="/address-books/{addressBookId}/contacts",
     *     operationId="contactStore",
     *     summary="Create a contact",
     *     description="Creates a contact (vCard) in an address book. first_name and last_name must both be sent, null if unknown; without them the request fails.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="An address book id from contactAddressBookIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"address_book_id"},
     *
     *             @OA\Property(property="address_book_id", description="Required but not used; send the same id as addressBookId.", type="integer", example=1),
     *             @OA\Property(property="full_name", description="Display name; defaults to first_name and last_name.", type="string", maxLength=255, nullable=true, example="John Doe"),
     *             @OA\Property(property="first_name", description="First name.", type="string", maxLength=255, nullable=true, example="John"),
     *             @OA\Property(property="last_name", description="Last name.", type="string", maxLength=255, nullable=true, example="Doe"),
     *             @OA\Property(property="middle_name", description="Middle name.", type="string", maxLength=255, nullable=true, example="William"),
     *             @OA\Property(property="prefix", description="Honorific prefix, e.g. Dr.", type="string", maxLength=50, nullable=true, example="Mr."),
     *             @OA\Property(property="suffix", description="Honorific suffix, e.g. Jr.", type="string", maxLength=50, nullable=true, example="Jr."),
     *             @OA\Property(property="email", description="Email addresses as a JSON-encoded string (not an array): [{""value"":""a@example.com"",""type"":""work""}]; type is e.g. home, work or internet.", type="string", nullable=true, example="[{&quot;value&quot;:&quot;john@example.com&quot;,&quot;type&quot;:&quot;work&quot;}]"),
     *             @OA\Property(property="phone", description="Phone numbers as a JSON-encoded string (not an array): [{""value"":""+49 30 1234"",""type"":""cell""}]; type is e.g. cell, home, work or voice.", type="string", nullable=true, example="[{&quot;value&quot;:&quot;555-1234&quot;,&quot;type&quot;:&quot;mobile&quot;}]"),
     *             @OA\Property(property="groups", description="Group names as a JSON-encoded string array, e.g. [""Family"",""Work""].", type="string", nullable=true, example="[&quot;Family&quot;,&quot;Work&quot;]"),
     *             @OA\Property(property="organization", description="Company or organisation.", type="string", maxLength=255, nullable=true, example="Acme Corp"),
     *             @OA\Property(property="title", description="Accepted but not stored.", type="string", maxLength=255, nullable=true, example="Developer"),
     *             @OA\Property(property="note", description="Free-text note.", type="string", nullable=true, example="Notes about this contact"),
     *             @OA\Property(property="photo", description="Accepted but not stored; set photos with contactPhotoUpdate.", type="string", nullable=true, example="base64-encoded-image"),
     *             @OA\Property(property="street", description="Street address.", type="string", maxLength=255, nullable=true, example="123 Main St"),
     *             @OA\Property(property="city", description="City.", type="string", maxLength=255, nullable=true, example="New York"),
     *             @OA\Property(property="state", description="State or region.", type="string", maxLength=255, nullable=true, example="NY"),
     *             @OA\Property(property="postal_code", description="Postal code.", type="string", maxLength=20, nullable=true, example="10001"),
     *             @OA\Property(property="country", description="Country.", type="string", maxLength=255, nullable=true, example="USA")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Contact created successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Contact")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function storeContact(StoreContactRequest $request, int $addressBookId): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $contact = $this->contactService->createContact($request->user(), $addressBook, $request->validated());

        return ApiResponse::success(new ContactResource($contact), 'Contact created successfully.', 201);
    }

    /**
     * @OA\Put(
     *     path="/address-books/{addressBookId}/contacts/{contactUri}",
     *     operationId="contactUpdate",
     *     summary="Update a contact",
     *     description="Changes the fields sent; a field sent as null or left out keeps its value, so fields cannot be cleared here. email, phone and groups replace the whole list.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="The id of the contact's address book, from contactIndex (address_book_id).",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="contactUri",
     *         in="path",
     *         required=true,
     *         description="The contact's uri from contactIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"address_book_id"},
     *
     *             @OA\Property(property="address_book_id", description="Required but not used; send the same id as addressBookId.", type="integer", example=1),
     *             @OA\Property(property="full_name", description="Display name. Null or omitted keeps the current one, but then it is reset to first_name and last_name.", type="string", maxLength=255, nullable=true, example="John Doe"),
     *             @OA\Property(property="first_name", description="First name. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="John"),
     *             @OA\Property(property="last_name", description="Last name. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="Doe"),
     *             @OA\Property(property="middle_name", description="Middle name. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="William"),
     *             @OA\Property(property="prefix", description="Honorific prefix, e.g. Dr. Null or omitted keeps the current value.", type="string", maxLength=50, nullable=true, example="Mr."),
     *             @OA\Property(property="suffix", description="Honorific suffix, e.g. Jr. Null or omitted keeps the current value.", type="string", maxLength=50, nullable=true, example="Jr."),
     *             @OA\Property(property="email", description="Email addresses as a JSON-encoded string (not an array): [{""value"":""a@example.com"",""type"":""work""}]; type is e.g. home, work or internet. Null or omitted keeps the current value.", type="string", nullable=true, example="[{&quot;value&quot;:&quot;john@example.com&quot;,&quot;type&quot;:&quot;work&quot;}]"),
     *             @OA\Property(property="phone", description="Phone numbers as a JSON-encoded string (not an array): [{""value"":""+49 30 1234"",""type"":""cell""}]; type is e.g. cell, home, work or voice. Null or omitted keeps the current value.", type="string", nullable=true, example="[{&quot;value&quot;:&quot;555-1234&quot;,&quot;type&quot;:&quot;mobile&quot;}]"),
     *             @OA\Property(property="groups", description="Group names as a JSON-encoded string array, e.g. [""Family"",""Work""]. Null or omitted keeps the current value.", type="string", nullable=true, example="[&quot;Family&quot;,&quot;Work&quot;]"),
     *             @OA\Property(property="organization", description="Company or organisation. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="Acme Corp"),
     *             @OA\Property(property="title", description="Accepted but not stored.", type="string", maxLength=255, nullable=true, example="Developer"),
     *             @OA\Property(property="note", description="Free-text note. Null or omitted keeps the current value.", type="string", nullable=true, example="Notes about this contact"),
     *             @OA\Property(property="photo", description="Accepted but not stored; set photos with contactPhotoUpdate.", type="string", nullable=true, example="base64-encoded-image"),
     *             @OA\Property(property="street", description="Street address. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="123 Main St"),
     *             @OA\Property(property="city", description="City. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="New York"),
     *             @OA\Property(property="state", description="State or region. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="NY"),
     *             @OA\Property(property="postal_code", description="Postal code. Null or omitted keeps the current value.", type="string", maxLength=20, nullable=true, example="10001"),
     *             @OA\Property(property="country", description="Country. Null or omitted keeps the current value.", type="string", maxLength=255, nullable=true, example="USA")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Contact updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Contact")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book or Contact not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse"))
     * )
     */
    public function updateContact(UpdateContactRequest $request, int $addressBookId, string $contactUri): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $contact = $this->contactService->getContactOrFail($addressBook, $contactUri);

        $contact = $this->contactService->updateContact($request->user(), $addressBook, $contact, $request->validated());

        if ($contact === null) {
            return ApiResponse::error('Error updating contact', 500);
        }

        return ApiResponse::success(new ContactResource($contact), 'Contact updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/address-books/{addressBookId}/contacts/{contactUri}",
     *     operationId="contactDestroy",
     *     summary="Delete a contact",
     *     description="Deletes a contact permanently.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="The id of the contact's address book, from contactIndex (address_book_id).",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="contactUri",
     *         in="path",
     *         required=true,
     *         description="The contact's uri from contactIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Contact deleted successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book or Contact not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function destroyContact(Request $request, int $addressBookId, string $contactUri): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $contact = $this->contactService->getContactOrFail($addressBook, $contactUri);

        if (! $this->contactService->destroyContact($request->user(), $addressBook, $contact)) {
            return ApiResponse::error('Error deleting contact', 500);
        }

        return ApiResponse::success(null, 'Contact deleted successfully.');
    }

    /**
     * @OA\Post(
     *     path="/address-books/{addressBookId}/contacts/{contactUri}/photo",
     *     operationId="contactPhotoUpdate",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="The id of the contact's address book, from contactIndex.",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="contactUri",
     *         in="path",
     *         required=true,
     *         description="The contact's uri from contactIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"photo"},
     *
     *                 @OA\Property(property="photo", type="string", format="binary")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Contact photo updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Contact")
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="No photo uploaded", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book or Contact not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function updateContactPhoto(AddContactPhotoRequest $request, int $addressBookId, string $contactUri): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $contact = $this->contactService->getContactOrFail($addressBook, $contactUri);

        if (! $request->hasFile('photo')) {
            return ApiResponse::error('No photo uploaded', 400);
        }

        $contact = $this->contactService->updateContactPhoto($request->user(), $addressBook, $contact, $request->file('photo'));

        if ($contact === null) {
            return ApiResponse::error('Error updating contact', 500);
        }

        return ApiResponse::success(new ContactResource($contact), 'Contact photo updated successfully.');
    }

    /**
     * @OA\Delete(
     *     path="/address-books/{addressBookId}/contacts/{contactUri}/photo",
     *     operationId="contactPhotoDestroy",
     *     summary="Remove a contact's photo",
     *     description="Deletes the photo from a contact; the contact is kept.",
     *     tags={"Contacts"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="addressBookId",
     *         in="path",
     *         required=true,
     *         description="The id of the contact's address book, from contactIndex (address_book_id).",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="contactUri",
     *         in="path",
     *         required=true,
     *         description="The contact's uri from contactIndex.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Contact updated successfully",
     *
     *         @OA\JsonContent(
     *             allOf={@OA\Schema(ref="#/components/schemas/SuccessResponse")},
     *
     *             @OA\Property(property="data", ref="#/components/schemas/Contact")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated", @OA\JsonContent(ref="#/components/schemas/ErrorResponse")),
     *     @OA\Response(response=404, description="Address Book or Contact not found", @OA\JsonContent(ref="#/components/schemas/ErrorResponse"))
     * )
     */
    public function removeContactPhoto(Request $request, int $addressBookId, string $contactUri): JsonResponse
    {
        $addressBook = $this->contactService->getAddressBookOrFail($request->user(), $addressBookId);

        $contact = $this->contactService->getContactOrFail($addressBook, $contactUri);

        $contact = $this->contactService->removeContactPhoto($request->user(), $addressBook, $contact);

        if ($contact === null) {
            return ApiResponse::error('Error updating contact', 500);
        }

        return ApiResponse::success(new ContactResource($contact), 'Contact updated successfully.');
    }
}
